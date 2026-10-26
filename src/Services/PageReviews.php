<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewDecision;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewRule;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewStatus;
use Dskripchenko\LaravelAdminWiki\Events\ReviewCompleted;
use Dskripchenko\LaravelAdminWiki\Events\ReviewRequested;
use Dskripchenko\LaravelAdminWiki\Events\ReviewVoteCast;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageReview;
use Dskripchenko\LaravelAdminWiki\Models\PageReviewVote;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Review and freshness of pages, without any process engine.
 *
 * draft ──submit──▶ in_review ──approve (rule met)──▶ published ──freshness──▶ outdated
 *   ▲                  │ request changes / withdraw          ▲                  │ confirm / publish
 *   └──────────────────┘                                     └──────────────────┘
 *
 * Every method is a command a host (or a process engine) may call, and
 * every transition is an event (ReviewRequested, ReviewVoteCast,
 * ReviewCompleted, PageStatusChanged). With `admin-wiki.review.auto_publish`
 * off, meeting the rule only completes the review; publishing is left to
 * publishApproved().
 *
 * The service does not check access; the caller does.
 */
class PageReviews
{
    public const MAX_REVIEWERS = 50;

    public function __construct(
        private readonly PageEditor $editor,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Sends the version waiting for approval (or a never-approved page's
     * current version) to reviewers. The submitter is never their own
     * reviewer.
     *
     * @param  iterable<mixed>  $reviewerIds
     */
    public function submit(Page $page, Authenticatable $by, iterable $reviewerIds, ?ReviewRule $rule = null, string $message = ''): PageReview
    {
        if ($page->trashed()) {
            throw new WikiException('Страница в корзине');
        }
        $self = UserKey::of($by);
        $reviewers = [];
        foreach ($reviewerIds as $id) {
            $id = is_scalar($id) ? trim((string) $id) : '';
            if (str_starts_with($id, 'user:')) {
                $id = trim(substr($id, 5));
            }
            if ($id !== '' && $id !== $self && mb_strlen($id) <= 64) {
                $reviewers[$id] = $id;
            }
        }
        if ($reviewers === []) {
            throw new WikiException('Укажите согласующих (кроме себя)');
        }
        if (count($reviewers) > self::MAX_REVIEWERS) {
            throw new WikiException('Не больше :max согласующих', ['max' => self::MAX_REVIEWERS]);
        }

        return DB::transaction(function () use ($page, $by, $reviewers, $rule, $message): PageReview {
            $locked = Page::query()->with('space')->whereKey($page->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === PageStatus::InReview) {
                throw new WikiException('Страница уже на согласовании');
            }
            $versionId = $locked->pending_version_id
                ?? ($locked->status === PageStatus::Draft ? $locked->current_version_id : null);
            if ($versionId === null) {
                throw new WikiException('Нет версии, которая ждёт согласования');
            }

            $review = PageReview::query()->create([
                'page_id' => $locked->id,
                'version_id' => $versionId,
                'status' => ReviewStatus::Open,
                'rule' => $rule ?? $locked->space->review_rule,
                'requested_by' => UserKey::of($by),
                'message' => trim($message) === '' ? null : mb_substr(trim($message), 0, 2000),
            ]);
            foreach ($reviewers as $reviewer) {
                PageReviewVote::query()->create(['review_id' => $review->id, 'reviewer_id' => $reviewer, 'decision' => ReviewDecision::Pending]);
            }
            $this->editor->setStatus($locked, PageStatus::InReview, $by);
            $page->setRawAttributes($locked->getAttributes(), true);
            $review->setRelation('page', $locked);
            $review->load('votes');

            $this->events->dispatch(new ReviewRequested($review, UserKey::of($by)));

            return $review;
        });
    }

    public function approve(PageReview $review, Authenticatable $reviewer, string $note = ''): PageReview
    {
        return $this->vote($review, $reviewer, ReviewDecision::Approved, $note);
    }

    public function requestChanges(PageReview $review, Authenticatable $reviewer, string $note): PageReview
    {
        if (trim($note) === '') {
            throw new WikiException('Напишите, что нужно изменить');
        }

        return $this->vote($review, $reviewer, ReviewDecision::ChangesRequested, $note);
    }

    /**
     * Publishes the version of an approved review. Refused when a newer
     * edit replaced it meanwhile.
     */
    public function publishApproved(PageReview $review, ?Authenticatable $user = null): void
    {
        if ($review->status !== ReviewStatus::Approved) {
            throw new WikiException('Согласование не завершено');
        }
        $page = Page::withTrashed()->with('space')->findOrFail($review->page_id);
        if ($page->pending_version_id !== $review->version_id
            && ! ($page->pending_version_id === null && $page->current_version_id === $review->version_id)) {
            throw new WikiException('Согласованную версию уже заменила новая правка');
        }
        $this->editor->promote($page, PageVersion::query()->findOrFail($review->version_id), $user);
    }

    /**
     * Takes an open review back; the page returns to draft.
     */
    public function withdraw(PageReview $review, Authenticatable $user): PageReview
    {
        return DB::transaction(function () use ($review, $user): PageReview {
            $locked = PageReview::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw new WikiException('Согласование уже завершено');
            }
            $review->forceFill(['status' => ReviewStatus::Withdrawn, 'decided_at' => now()])->save();
            $this->editor->setStatus($review->page, PageStatus::Draft, $user);

            return $review;
        });
    }

    /**
     * The latest review of the page's version waiting for approval (or of
     * a never-approved current version), with its votes.
     */
    public function latest(Page $page): ?PageReview
    {
        $versionId = $page->pending_version_id ?? $page->current_version_id;
        if ($versionId === null) {
            return null;
        }
        $review = PageReview::query()->with('votes')->where('page_id', $page->id)->where('version_id', $versionId)
            ->whereNotIn('status', [ReviewStatus::Superseded->value, ReviewStatus::Withdrawn->value])
            ->orderByDesc('id')->first();
        $review?->setRelation('page', $page);

        return $review;
    }

    /**
     * Open reviews waiting for the user's vote — a "to review" list.
     *
     * @return Builder<PageReview>
     */
    public function awaiting(Authenticatable $reviewer): Builder
    {
        return PageReview::query()->where('status', ReviewStatus::Open->value)
            ->whereIn('id', PageReviewVote::query()->where('reviewer_id', (string) UserKey::of($reviewer))
                ->where('decision', ReviewDecision::Pending->value)->select('review_id'));
    }

    /**
     * Marks outdated the published pages of spaces with a freshness period
     * that nobody published or confirmed within it.
     *
     * @return list<int> the pages marked
     */
    public function markOutdated(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $marked = [];
        foreach (Space::query()->whereNotNull('freshness_days')->where('freshness_days', '>', 0)->get() as $space) {
            $cutoff = $now->copy()->subDays((int) $space->freshness_days);
            Page::query()->where('space_id', $space->id)
                ->where('status', PageStatus::Published->value)
                ->whereNull('archived_at')
                ->where(static fn ($q) => $q->where('verified_at', '<', $cutoff)
                    ->orWhere(static fn ($q) => $q->whereNull('verified_at')->where('updated_at', '<', $cutoff)))
                ->chunkById(200, function ($pages) use (&$marked): void {
                    foreach ($pages as $page) {
                        $this->editor->setStatus($page, PageStatus::Outdated);
                        $marked[] = $page->id;
                    }
                });
        }

        return $marked;
    }

    /**
     * "Still current": an outdated page becomes published again, and its
     * freshness period starts over.
     */
    public function confirmFresh(Page $page, ?Authenticatable $user = null): void
    {
        if ($page->status !== PageStatus::Outdated) {
            throw new WikiException('Страница не помечена устаревшей');
        }
        $this->editor->setStatus($page, PageStatus::Published, $user);
    }

    private function vote(PageReview $review, Authenticatable $reviewer, ReviewDecision $decision, string $note): PageReview
    {
        $key = (string) UserKey::of($reviewer);

        $published = false;
        $review = DB::transaction(function () use ($review, $key, $decision, $note, $reviewer, &$published): PageReview {
            $locked = PageReview::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw new WikiException('Согласование уже завершено');
            }
            $vote = PageReviewVote::query()->where('review_id', $locked->id)->where('reviewer_id', $key)->first();
            if ($vote === null) {
                throw new WikiException('Вас нет среди согласующих этой версии');
            }
            if ($vote->decision !== ReviewDecision::Pending) {
                throw new WikiException('Вы уже высказались по этой версии');
            }
            $vote->forceFill(['decision' => $decision, 'note' => trim($note) === '' ? null : mb_substr(trim($note), 0, 1000), 'decided_at' => now()])->save();
            $locked->setRelation('page', Page::withTrashed()->with('space')->findOrFail($locked->page_id));
            $this->events->dispatch(new ReviewVoteCast($locked, $vote));

            $votes = PageReviewVote::query()->where('review_id', $locked->id)->get();
            $approved = $votes->filter(static fn (PageReviewVote $v): bool => $v->decision === ReviewDecision::Approved)->count();
            $outcome = match (true) {
                $decision === ReviewDecision::ChangesRequested => ReviewStatus::ChangesRequested,
                $locked->rule === ReviewRule::Any && $approved > 0, $approved === $votes->count() => ReviewStatus::Approved,
                default => null,
            };
            if ($outcome === null) {
                return $locked;
            }

            $locked->forceFill(['status' => $outcome, 'decided_at' => now()])->save();
            if ($outcome === ReviewStatus::ChangesRequested) {
                $this->editor->setStatus($locked->page, PageStatus::Draft, $reviewer);
            } elseif ((bool) config('admin-wiki.review.auto_publish', true)) {
                $this->publishApproved($locked, $reviewer);
                $published = true;
            }
            $this->events->dispatch(new ReviewCompleted($locked, $published));

            return $locked;
        });
        $review->load('votes');

        return $review;
    }

    /**
     * Reviewer ids of a review.
     *
     * @return list<string>
     */
    public static function reviewerIds(PageReview $review): array
    {
        return Cast::strings($review->votes->pluck('reviewer_id'));
    }
}
