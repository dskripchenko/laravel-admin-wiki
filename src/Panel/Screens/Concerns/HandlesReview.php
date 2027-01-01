<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns;

use Dskripchenko\LaravelAdmin\Action\Action;
use Dskripchenko\LaravelAdmin\Action\Button;
use Dskripchenko\LaravelAdmin\Action\ModalAction;
use Dskripchenko\LaravelAdmin\Contracts\Renderable;
use Dskripchenko\LaravelAdmin\Field\Input;
use Dskripchenko\LaravelAdmin\Field\Select;
use Dskripchenko\LaravelAdmin\Field\TagsInput;
use Dskripchenko\LaravelAdmin\Field\Textarea;
use Dskripchenko\LaravelAdmin\Layout\Layout;
use Dskripchenko\LaravelAdmin\Resource\ActionFailedException;
use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewDecision;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewRule;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageReview;
use Dskripchenko\LaravelAdminWiki\Models\PageReviewVote;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;
use Dskripchenko\LaravelAdminWiki\Services\PageEditor;
use Dskripchenko\LaravelAdminWiki\Services\PageReviews;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Review on the page screen: the status, the version waiting for approval
 * and its diff, the votes, and submit, approve, request changes, withdraw
 * and "still current".
 */
trait HandlesReview
{
    private PageReview|false|null $latestReview = null;

    /** @var array<string, string>|null */
    private ?array $reviewerNames = null;

    protected function latestReview(Page $page): ?PageReview
    {
        if ($this->latestReview === null) {
            $this->latestReview = app(PageReviews::class)->latest($page) ?? false;
        }

        return $this->latestReview === false ? null : $this->latestReview;
    }

    /**
     * The version an edit builds on: the one waiting for approval, or the
     * current one.
     */
    protected function headVersion(Page $page): ?PageVersion
    {
        if ($page->pending_version_id !== null && $this->canEdit($page)) {
            return $page->pendingVersion;
        }

        return $page->currentVersion;
    }

    /**
     * @return array<string, mixed>
     */
    protected function reviewState(Page $page): array
    {
        $review = $this->latestReview($page);

        return [
            'page_status' => $page->status->value,
            'review_required' => $page->space->review_required,
            'pending_version' => $page->pendingVersion?->number,
            'review' => $review === null ? null : [
                'id' => $review->id,
                'status' => $review->status->value,
                'rule' => $review->rule->value,
                'version' => $review->version_id,
                'message' => $review->message,
                'votes' => array_values($review->votes->map(fn (PageReviewVote $vote): array => [
                    'reviewer_id' => $vote->reviewer_id,
                    'reviewer' => $this->reviewerName($review, $vote->reviewer_id),
                    'decision' => $vote->decision->value,
                    'note' => $vote->note,
                    'decided_at' => self::datetime($vote->decided_at),
                ])->all()),
            ],
        ];
    }

    protected function reviewNote(Page $page): string
    {
        $pending = $page->pendingVersion;
        $current = $page->currentVersion->number ?? 0;
        if ($pending !== null) {
            return '*'.__('Версия v:pending ждёт согласования (:status); читатели видят опубликованную версию v:current.', [
                'pending' => $pending->number,
                'status' => mb_strtolower((string) __(PageStatus::labels()[$page->status->value])),
                'current' => $current,
            ]).'*';
        }
        if ($page->status === PageStatus::Outdated) {
            return '*'.__('Страница устарела: подтвердите, что она актуальна, или обновите её.').'*';
        }
        if ($page->space->review_required && in_array($page->status, [PageStatus::Draft, PageStatus::InReview], true)) {
            return '*'.__('Страница ещё не согласована.').'*';
        }

        return '';
    }

    /**
     * The "Review" tab: what would be published and who said what.
     *
     * @return list<Renderable>
     */
    protected function reviewTab(Page $page): array
    {
        $out = [];
        $pending = $page->pendingVersion;
        $current = $page->currentVersion;
        if ($pending !== null && $current !== null && $this->mayReadPending($page)) {
            $diff = app(PageEditor::class)->diff($current, $pending);
            $out[] = Layout::markdown(Markdown::link((string) __('Изменения v:from → v:to', ['from' => $current->number, 'to' => $pending->number]), $this->urls()->diff($page->space->key, $page->slug, $current->number, $pending->number)));
            $out[] = $diff->isEmpty()
                ? Layout::markdown(__('Текст версий совпадает.'))
                : Layout::code($diff->unified('v'.$current->number, 'v'.$pending->number), 'diff')->maxHeight('50vh');
        }
        $review = $this->latestReview($page);
        if ($review !== null) {
            $labels = ReviewDecision::labels();
            $rows = [
                '**'.__('Согласование #:id', ['id' => $review->id]).'** · '.__(ReviewRule::labels()[$review->rule->value]),
                '',
                '| '.__('Согласующий').' | '.__('Решение').' | '.__('Комментарий').' |',
                '|---|---|---|',
            ];
            foreach ($review->votes as $vote) {
                $rows[] = '| '.Markdown::cell($this->reviewerName($review, $vote->reviewer_id)).' | '.__($labels[$vote->decision->value])
                    .' | '.Markdown::cell((string) $vote->note).' |';
            }
            $out[] = Layout::markdown(implode("\n", $rows));
        }

        return $out === [] ? [Layout::markdown(__('Нет версии, которая ждёт согласования.'))] : $out;
    }

    /**
     * Unpublished versions are for the page's editors and for the
     * reviewers of the open review.
     */
    protected function mayReadPending(Page $page): bool
    {
        if ($this->canEdit($page)) {
            return true;
        }
        $user = $this->user();
        $review = $this->latestReview($page);

        return $user !== null && $review !== null && $review->isOpen()
            && in_array(UserKey::of($user), PageReviews::reviewerIds($review), true);
    }

    protected function hasReviewTab(Page $page): bool
    {
        return $page->space->review_required || $page->pending_version_id !== null || $this->latestReview($page) !== null;
    }

    /**
     * @return list<Action>
     */
    protected function reviewActions(Page $page, bool $canEdit): array
    {
        $user = $this->user();
        $review = $this->latestReview($page);
        $myVote = $review !== null && $review->isOpen() && $user !== null
            ? $review->votes->first(fn (PageReviewVote $v): bool => $v->reviewer_id === UserKey::of($user) && $v->decision === ReviewDecision::Pending)
            : null;
        $canVote = $myVote !== null && $this->pageAccess()->canView($user, $page);

        return [
            ModalAction::make(__('На согласование'))->withName('submit_review')->method('submitReview')->icon('send')
                ->permission(Permissions::EDIT)
                ->canSee($canEdit && $page->space->review_required && $page->status === PageStatus::Draft)
                ->fields([
                    TagsInput::make('reviewers')->title(__('Согласующие (id пользователей)'))->required(),
                    Select::make('review_rule')->title(__('Нужно одобрение'))->options(ReviewRule::labels())->default($page->space->review_rule->value)->required(),
                    Textarea::make('review_message')->title(__('Что изменилось и на что обратить внимание')),
                ]),
            ModalAction::make(__('Согласовать'))->withName('approve_review')->method('approveReview')->icon('check')->primary()
                ->canSee($canVote)->fields([
                    Input::make('review_note')->title(__('Комментарий (необязательно)')),
                ]),
            ModalAction::make(__('Нужны правки'))->withName('request_changes')->method('requestChanges')->icon('x')
                ->canSee($canVote)->fields([
                    Textarea::make('review_note')->title(__('Что нужно изменить'))->required(),
                ]),
        ];
    }

    /**
     * Withdraw and "still current", for the "More" menu.
     *
     * @return list<Action>
     */
    protected function reviewMenuActions(Page $page, bool $canEdit): array
    {
        return [
            Button::make(__('Отозвать с согласования'))->withName('withdraw_review')->method('withdrawReview')
                ->permission(Permissions::EDIT)->canSee($canEdit && $page->status === PageStatus::InReview)
                ->confirm(__('Отозвать версию с согласования?')),
            Button::make(__('Подтвердить актуальность'))->withName('confirm_fresh')->method('confirmFresh')
                ->permission(Permissions::EDIT)->canSee($canEdit && $page->status === PageStatus::Outdated),
        ];
    }

    /**
     * Sends the current version of the page to be approved.
     *
     * @input integer $page_id The page.
     * @input array $reviewers The people who approve, by id; a single string with commas is taken as well.
     * @input string ?$review_rule How many must approve [all, any]
     * @input string ?$review_message A word to the reviewers.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function submitReview(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $reviewers = $state['reviewers'] ?? [];
        if (is_string($reviewers)) {
            $reviewers = explode(',', $reviewers);
        }
        $rule = ReviewRule::tryFrom(Cast::string($state['review_rule'] ?? ''));
        $this->attempt(fn () => app(PageReviews::class)->submit($page, $user, is_array($reviewers) ? $reviewers : [], $rule, Cast::string($state['review_message'] ?? '')));

        return ['message' => __('Отправлено на согласование'), 'refresh' => true];
    }

    /**
     * Approves the version under review. The last approval publishes it.
     *
     * @input integer $page_id The page.
     * @input string ?$review_note The note of the approval.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function approveReview(array $state): array
    {
        $page = $this->pageOf($state);
        [$review, $user] = $this->openReviewFor($page);
        $review = $this->attempt(fn () => app(PageReviews::class)->approve($review, $user, Cast::string($state['review_note'] ?? '')));
        $published = $page->fresh()?->status === PageStatus::Published;

        return ['message' => $published ? __('Согласовано и опубликовано') : __('Ваше согласование учтено'), 'refresh' => true, 'review_status' => $review->status->value];
    }

    /**
     * Sends the version under review back to its author with remarks.
     *
     * @input integer $page_id The page.
     * @input string ?$review_note The remarks.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function requestChanges(array $state): array
    {
        $page = $this->pageOf($state);
        [$review, $user] = $this->openReviewFor($page);
        $this->attempt(fn () => app(PageReviews::class)->requestChanges($review, $user, Cast::string($state['review_note'] ?? '')));

        return ['message' => __('Автор получит ваши замечания'), 'refresh' => true];
    }

    /**
     * Takes the version back from review.
     *
     * @input integer $page_id The page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function withdrawReview(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $review = $this->latestReview($page);
        if ($review === null || ! $review->isOpen()) {
            throw new ActionFailedException(__('Страница не на согласовании'));
        }
        $this->attempt(fn () => app(PageReviews::class)->withdraw($review, $user));

        return ['message' => __('Версия отозвана с согласования'), 'refresh' => true];
    }

    /**
     * Marks a page that was flagged as outdated as up to date.
     *
     * @input integer $page_id The page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function confirmFresh(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $this->attempt(fn () => app(PageReviews::class)->confirmFresh($page, $user));

        return ['message' => __('Страница отмечена актуальной'), 'refresh' => true];
    }

    /**
     * @return array{0: PageReview, 1: \Illuminate\Contracts\Auth\Authenticatable}
     */
    private function openReviewFor(Page $page): array
    {
        $user = $this->user();
        if ($user === null || ! $this->pageAccess()->canView($user, $page)) {
            throw new HttpException(403, (string) __('Нет доступа к странице'));
        }
        $review = $this->latestReview($page);
        if ($review === null || ! $review->isOpen()) {
            throw new ActionFailedException(__('Страница не на согласовании'));
        }

        return [$review, $user];
    }

    private function reviewerName(PageReview $review, string $id): string
    {
        $this->reviewerNames ??= app(UserDirectory::class)->names(PageReviews::reviewerIds($review));

        return $this->reviewerNames[$id] ?? $id;
    }
}
