<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Content\ContentValidator;
use Dskripchenko\LaravelAdminWiki\Diff\Differ;
use Dskripchenko\LaravelAdminWiki\Diff\DiffResult;
use Dskripchenko\LaravelAdminWiki\Diff\ThreeWayMerge;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewStatus;
use Dskripchenko\LaravelAdminWiki\Events\PageStatusChanged;
use Dskripchenko\LaravelAdminWiki\Events\PageVersionDrafted;
use Dskripchenko\LaravelAdminWiki\Events\PageVersionPublished;
use Dskripchenko\LaravelAdminWiki\Exceptions\EditConflict;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageDraft;
use Dskripchenko\LaravelAdminWiki\Models\PageReview;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Versions, drafts and the optimistic concurrency of edits.
 *
 * Every publish appends an immutable PageVersion and points the page at it.
 * An edit names the version it started from; when another publish happened
 * meanwhile the two edits are merged three-way against that base, and only
 * an unresolvable overlap is refused with an EditConflict.
 */
class PageEditor
{
    public function __construct(
        private readonly ContentValidator $validator,
        private readonly ThreeWayMerge $merger,
        private readonly Differ $differ,
        private readonly Dispatcher $events,
        private readonly CommentThreads $comments,
    ) {}

    /**
     * Publishes an edit. On a page of a space that requires review, an edit
     * of a published page is written as the pending version instead
     * (`PublishResult::$pending`): the published version stays current until
     * PageReviews approves the pending one.
     *
     * @param  int|null  $baseVersionId  the version the edit started from; null skips the check
     * @param  bool  $keepDraft  leave the user's draft alone: the published text is not theirs (an accepted proposal)
     *
     * @throws EditConflict
     * @throws WikiException
     */
    public function publish(Page $page, string $body, ?string $title = null, ?int $baseVersionId = null, ?Authenticatable $user = null, string $message = '', bool $keepDraft = false): PublishResult
    {
        if ($page->trashed()) {
            throw new WikiException('Страница в корзине');
        }
        $this->validator->validate($page->kind, $body);
        $title = $title === null ? null : self::title($title);

        return DB::transaction(function () use ($page, $body, $title, $baseVersionId, $user, $message, $keepDraft): PublishResult {
            // Serialises concurrent publishes of one page where the database
            // supports row locks; the unique (page_id, number) index is the
            // backstop elsewhere.
            $locked = Page::query()->with('space')->whereKey($page->id)->lockForUpdate()->firstOrFail();
            // The head is what the next edit builds on: the version waiting
            // for approval when there is one, the current one otherwise.
            $headId = $locked->pending_version_id ?? $locked->current_version_id;
            $head = $headId === null ? null : PageVersion::query()->find($headId);
            $title ??= $head->title ?? $locked->title;

            $merged = false;
            if ($baseVersionId !== null && $head !== null && $baseVersionId !== $head->id) {
                $base = PageVersion::query()->where('page_id', $page->id)->find($baseVersionId);
                if ($base === null) {
                    throw new WikiException('Базовая версия не найдена');
                }
                $merge = $this->merger->merge($base->body, $body, $head->body, (string) __('ваша правка'), (string) __('версия :number', ['number' => $head->number]));
                if (! $merge->isClean()) {
                    throw new EditConflict($page, $base, $head, $body, $merge);
                }
                $body = $merge->text;
                $merged = true;
                // The title merges like a one-line text.
                if ($title === $base->title) {
                    $title = $head->title;
                }
            }

            $pending = $this->needsApproval($locked);
            if ($head !== null && $head->body === $body && $head->title === $title) {
                if (! $keepDraft) {
                    $this->deleteDraft($page, $user);
                }

                return new PublishResult($head, false, $merged, $locked->pending_version_id === $head->id);
            }

            $version = $pending
                ? $this->appendPending($locked, $title, $body, $user, $message)
                : $this->append($locked, $title, $body, $user, $message);
            $page->setRawAttributes($locked->getAttributes(), true);
            $page->setRelation('currentVersion', $locked->currentVersion);
            if (! $keepDraft) {
                $this->deleteDraft($page, $user);
            }

            return new PublishResult($version, true, $merged, $pending);
        });
    }

    /**
     * A new version with the body and title of an old one.
     */
    public function restoreVersion(Page $page, int $number, ?Authenticatable $user = null, string $message = ''): PageVersion
    {
        $old = $this->version($page, $number);
        $message = $message !== '' ? $message : (string) __('Восстановлена версия :number', ['number' => $number]);

        return $this->publish($page, $old->body, $old->title, null, $user, $message)->version;
    }

    public function version(Page $page, int $number): PageVersion
    {
        $version = PageVersion::query()->where('page_id', $page->id)->where('number', $number)->first();
        if ($version === null) {
            throw new WikiException('Версия :number не найдена', ['number' => $number]);
        }

        return $version;
    }

    public function diff(PageVersion $from, PageVersion $to): DiffResult
    {
        return $this->differ->diff($from->body, $to->body);
    }

    /**
     * Saves (or replaces) the user's draft of the page — the autosave target.
     */
    public function saveDraft(Page $page, Authenticatable $user, string $body, ?string $title = null, ?int $baseVersionId = null): PageDraft
    {
        $max = Cast::config('admin-wiki.content.max_body', 1048576);
        if (strlen($body) > $max) {
            throw new WikiException('Текст страницы больше :max байт', ['max' => $max]);
        }

        /** @var PageDraft */
        return PageDraft::query()->updateOrCreate(
            ['page_id' => $page->id, 'user_id' => (string) UserKey::of($user)],
            [
                'title' => self::title($title ?? $page->title),
                'body' => $body,
                'base_version_id' => $baseVersionId ?? $page->current_version_id,
            ],
        );
    }

    public function draft(Page $page, ?Authenticatable $user): ?PageDraft
    {
        $key = UserKey::of($user);

        return $key === null ? null : PageDraft::query()->where('page_id', $page->id)->where('user_id', $key)->first();
    }

    public function discardDraft(Page $page, Authenticatable $user): bool
    {
        return $this->deleteDraft($page, $user) > 0;
    }

    /**
     * Writes the next version and makes it current. The caller holds the
     * transaction. In a space that requires review the page stays a draft
     * until its first approval.
     */
    public function append(Page $page, string $title, string $body, ?Authenticatable $user, string $message): PageVersion
    {
        $version = $this->writeVersion($page, $title, $body, $user, $message);
        $this->makeCurrent($page, $version, $user, $this->reviewRequired($page) ? PageStatus::Draft : PageStatus::Published);

        return $version;
    }

    /**
     * Writes the next version as the one waiting for approval; the current
     * version stays. The caller holds the transaction.
     */
    public function appendPending(Page $page, string $title, string $body, ?Authenticatable $user, string $message): PageVersion
    {
        $version = $this->writeVersion($page, $title, $body, $user, $message);
        $from = $page->status;
        $page->forceFill([
            'pending_version_id' => $version->id,
            'status' => PageStatus::Draft,
            'updated_by' => UserKey::of($user),
        ])->save();
        $page->setRelation('pendingVersion', $version);

        $this->events->dispatch(new PageVersionDrafted($page, $version, UserKey::of($user)));
        $this->statusChanged($page, $from, $user);

        return $version;
    }

    /**
     * Publishes an approved version: it becomes current (or, when it already
     * is — a page approved for the first time — the page just becomes
     * published).
     */
    public function promote(Page $page, PageVersion $version, ?Authenticatable $user = null): void
    {
        if ($version->page_id !== $page->id) {
            throw new WikiException('Версия :number не найдена', ['number' => $version->number]);
        }
        DB::transaction(function () use ($page, $version, $user): void {
            $locked = Page::query()->whereKey($page->id)->lockForUpdate()->firstOrFail();
            if ($locked->current_version_id === $version->id) {
                $from = $locked->status;
                $locked->forceFill(['status' => PageStatus::Published, 'verified_at' => now(), 'pending_version_id' => null])->save();
                $this->statusChanged($locked, $from, $user);
            } else {
                $this->makeCurrent($locked, $version, $user, PageStatus::Published);
            }
            $page->setRawAttributes($locked->getAttributes(), true);
            $page->setRelation('currentVersion', $version);
        });
    }

    /**
     * Sets the page's status (outdated, back to published, ...) and reports
     * the change.
     */
    public function setStatus(Page $page, PageStatus $status, ?Authenticatable $user = null): void
    {
        $from = $page->status;
        $page->forceFill(['status' => $status] + ($status === PageStatus::Published ? ['verified_at' => now()] : []))->save();
        $this->statusChanged($page, $from, $user);
    }

    /**
     * Whether the space of the page wants approval before publishing.
     */
    public function reviewRequired(Page $page): bool
    {
        return $page->space->review_required;
    }

    private function writeVersion(Page $page, string $title, string $body, ?Authenticatable $user, string $message): PageVersion
    {
        $number = Cast::int(PageVersion::query()->where('page_id', $page->id)->max('number')) + 1;
        $version = PageVersion::query()->create([
            'page_id' => $page->id,
            'number' => $number,
            'title' => $title,
            'body' => $body,
            'hash' => PageVersion::hashOf($body),
            'author_id' => UserKey::of($user),
            'message' => mb_substr(trim($message), 0, 500),
        ]);
        // A review of an older version no longer reviews what would be published.
        PageReview::query()->where('page_id', $page->id)->where('status', ReviewStatus::Open->value)
            ->update(['status' => ReviewStatus::Superseded->value, 'updated_at' => now()]);

        return $version;
    }

    private function makeCurrent(Page $page, PageVersion $version, ?Authenticatable $user, PageStatus $status): void
    {
        $from = $page->status;
        $page->forceFill([
            'current_version_id' => $version->id,
            'pending_version_id' => null,
            'title' => $version->title,
            'updated_by' => UserKey::of($user),
            'status' => $status,
            'verified_at' => $status === PageStatus::Published ? now() : $page->verified_at,
        ])->save();
        $page->setRelation('currentVersion', $version);
        $page->setRelation('pendingVersion', null);
        // Inside the publishing transaction: the comments move with the text
        // or are orphaned atomically with the new version.
        $this->comments->reanchor($page, $version);

        $this->events->dispatch(new PageVersionPublished($page, $version, UserKey::of($user)));
        $this->statusChanged($page, $from, $user);
    }

    /**
     * An edit of an approved page in a space that requires review waits
     * for approval; a page that was never approved is simply edited.
     */
    private function needsApproval(Page $page): bool
    {
        return $this->reviewRequired($page) && $page->current_version_id !== null
            && ($page->pending_version_id !== null || in_array($page->status, [PageStatus::Published, PageStatus::Outdated], true));
    }

    private function statusChanged(Page $page, PageStatus $from, ?Authenticatable $user): void
    {
        if ($page->status !== $from) {
            $this->events->dispatch(new PageStatusChanged($page, $from, $page->status, UserKey::of($user)));
        }
    }

    public static function title(string $title): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        if ($title === '') {
            throw new WikiException('Укажите заголовок страницы');
        }

        return mb_substr($title, 0, 255);
    }

    private function deleteDraft(Page $page, ?Authenticatable $user): int
    {
        $key = UserKey::of($user);

        return $key === null ? 0 : Cast::int(PageDraft::query()->where('page_id', $page->id)->where('user_id', $key)->delete());
    }
}
