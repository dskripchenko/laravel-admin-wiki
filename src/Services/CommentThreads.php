<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Anchoring\AnchorMatch;
use Dskripchenko\LaravelAdminWiki\Anchoring\QuoteAnchorer;
use Dskripchenko\LaravelAdminWiki\Anchoring\TextQuoteSelector;
use Dskripchenko\LaravelAdminWiki\Enums\AnchorStatus;
use Dskripchenko\LaravelAdminWiki\Events\CommentsReanchored;
use Dskripchenko\LaravelAdminWiki\Events\CommentThreadResolved;
use Dskripchenko\LaravelAdminWiki\Events\PageCommentAdded;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageComment;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Inline comment threads anchored to quotes of the page's Markdown.
 *
 * A thread is started on the current version. When another version becomes
 * current, every open thread is looked up again by its quote and context
 * (QuoteAnchorer): found, it moves along; gone, it is orphaned — and comes
 * back should a later version bring the quote back. PageEditor calls
 * reanchor() inside the publishing transaction; threads() also catches up
 * lazily, should a version have been written another way.
 *
 * The service does not check access; the caller does.
 */
class CommentThreads
{
    public const MAX_BODY = 10000;

    public const MAX_QUOTE = 5000;

    public function __construct(
        private readonly QuoteAnchorer $anchorer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Starts a thread on the current version. With a quote the thread is
     * anchored to it — the occurrence that best fits the optional context,
     * nearest to `$near`; without one it is about the page as a whole.
     *
     * @throws WikiException when the quote is not in the current version
     */
    public function start(Page $page, Authenticatable $author, string $body, string $quote = '', ?int $near = null, string $prefix = '', string $suffix = ''): PageComment
    {
        $version = $this->currentVersion($page);
        $selector = null;
        if (trim($quote) !== '') {
            if (mb_strlen($quote) > self::MAX_QUOTE) {
                throw new WikiException('Цитата длиннее :max символов', ['max' => self::MAX_QUOTE]);
            }
            $selector = $this->anchorer->select($version->body ?? '', $quote, $near, $prefix, $suffix);
            if ($selector === null) {
                throw new WikiException('Цитата не найдена в текущей версии страницы');
            }
        }

        return $this->create($page, $author, $body, $version, $selector);
    }

    /**
     * Starts a thread on a range of the current version's Markdown, given
     * in code points — for a client that knows the selection.
     */
    public function startAt(Page $page, Authenticatable $author, string $body, int $start, int $end): PageComment
    {
        $version = $this->currentVersion($page);
        $selector = $this->anchorer->describe($version->body ?? '', $start, $end);
        if (trim($selector->exact) === '') {
            throw new WikiException('Выделите текст для комментария');
        }

        return $this->create($page, $author, $body, $version, $selector);
    }

    /**
     * @throws WikiException when the thread is resolved
     */
    public function reply(PageComment $thread, Authenticatable $author, string $body): PageComment
    {
        $thread = $this->root($thread);
        if ($thread->isResolved()) {
            throw new WikiException('Обсуждение закрыто: откройте его снова, чтобы ответить');
        }
        $body = self::body($body);

        return DB::transaction(function () use ($thread, $author, $body): PageComment {
            $reply = PageComment::query()->create([
                'page_id' => $thread->page_id,
                'parent_id' => $thread->id,
                'author_id' => UserKey::of($author),
                'body' => $body,
            ]);
            $this->events->dispatch(new PageCommentAdded($reply));

            return $reply;
        });
    }

    public function resolve(PageComment $thread, Authenticatable $user): PageComment
    {
        $thread = $this->root($thread);
        if ($thread->isResolved()) {
            return $thread;
        }

        return DB::transaction(function () use ($thread, $user): PageComment {
            $thread->forceFill(['resolved_at' => now(), 'resolved_by' => UserKey::of($user)])->save();
            $this->events->dispatch(new CommentThreadResolved($thread, true, UserKey::of($user)));

            return $thread;
        });
    }

    /**
     * Reopens a thread and looks its quote up in the current version: it
     * may have been resolved several versions ago.
     */
    public function reopen(PageComment $thread, Authenticatable $user): PageComment
    {
        $thread = $this->root($thread);
        if (! $thread->isResolved()) {
            return $thread;
        }

        return DB::transaction(function () use ($thread, $user): PageComment {
            $thread->forceFill(['resolved_at' => null, 'resolved_by' => null])->save();
            $version = $thread->page->current_version_id === null ? null : PageVersion::query()->find($thread->page->current_version_id);
            if ($version !== null && $thread->selector() !== null) {
                $this->place($thread, $version);
            }
            $this->events->dispatch(new CommentThreadResolved($thread, false, UserKey::of($user)));

            return $thread;
        });
    }

    /**
     * Carries the open quoted threads of the page over to the version (the
     * current one by default). Threads already checked against it are left
     * alone.
     *
     * @return array{anchored: list<int>, orphaned: list<int>}
     */
    public function reanchor(Page $page, ?PageVersion $version = null): array
    {
        $version ??= $page->current_version_id === null ? null : PageVersion::query()->find($page->current_version_id);
        $result = ['anchored' => [], 'orphaned' => []];
        if ($version === null) {
            return $result;
        }
        $threads = $this->openQuoted($page)
            ->where(static fn ($q) => $q->whereNull('version_id')->orWhere('version_id', '!=', $version->id))
            ->get();
        foreach ($threads as $thread) {
            $found = $this->place($thread, $version);
            $result[$found ? 'anchored' : 'orphaned'][] = $thread->id;
        }
        if ($threads->isNotEmpty()) {
            $this->events->dispatch(new CommentsReanchored($page, $version, $result['anchored'], $result['orphaned']));
        }

        return $result;
    }

    /**
     * The threads of the page with their replies, grouped: anchored ones in
     * text order, page-level ones, orphaned ones, and the resolved ones,
     * newest first.
     *
     * @return array{anchored: list<PageComment>, page: list<PageComment>, orphaned: list<PageComment>, resolved: list<PageComment>}
     */
    public function threads(Page $page, int $resolvedLimit = 50): array
    {
        if ($page->current_version_id !== null
            && $this->openQuoted($page)->where(static fn ($q) => $q->whereNull('version_id')->orWhere('version_id', '!=', $page->current_version_id))->exists()) {
            DB::transaction(fn () => $this->reanchor($page));
        }

        $open = PageComment::query()->with('replies')->where('page_id', $page->id)->whereNull('parent_id')->whereNull('resolved_at')
            ->orderBy('offset_start')->orderBy('id')->get();
        $groups = ['anchored' => [], 'page' => [], 'orphaned' => [], 'resolved' => []];
        foreach ($open as $thread) {
            $groups[match ($thread->anchor_status) {
                AnchorStatus::Orphaned => 'orphaned',
                AnchorStatus::Anchored => 'anchored',
                default => 'page',
            }][] = $thread;
        }
        $groups['resolved'] = array_values(PageComment::query()->with('replies')->where('page_id', $page->id)->whereNull('parent_id')
            ->whereNotNull('resolved_at')->orderByDesc('resolved_at')->orderByDesc('id')->limit($resolvedLimit)->get()->all());

        return $groups;
    }

    /**
     * A thread of the page by id.
     */
    public function thread(Page $page, int $id): ?PageComment
    {
        $thread = PageComment::query()->where('page_id', $page->id)->whereNull('parent_id')->find($id);
        $thread?->setRelation('page', $page);

        return $thread;
    }

    private function create(Page $page, Authenticatable $author, string $body, ?PageVersion $version, ?TextQuoteSelector $selector): PageComment
    {
        $body = self::body($body);

        return DB::transaction(function () use ($page, $author, $body, $version, $selector): PageComment {
            $thread = PageComment::query()->create([
                'page_id' => $page->id,
                'version_id' => $version?->id,
                'author_id' => UserKey::of($author),
                'body' => $body,
                'quote' => $selector?->exact,
                'prefix' => $selector?->prefix,
                'suffix' => $selector?->suffix,
                'offset_start' => $selector?->start,
                'offset_end' => $selector?->end(),
                'anchor_status' => $selector === null ? AnchorStatus::Page : AnchorStatus::Anchored,
            ]);
            $thread->setRelation('page', $page);
            $this->events->dispatch(new PageCommentAdded($thread));

            return $thread;
        });
    }

    /**
     * Looks the thread's quote up in the version and stores the outcome.
     * An orphaned thread keeps its last known quote and context, so it can
     * still be found again later.
     */
    private function place(PageComment $thread, PageVersion $version): bool
    {
        $selector = $thread->selector();
        $match = $selector === null ? null : $this->anchorer->locate($version->body, $selector);
        $thread->forceFill($match instanceof AnchorMatch ? [
            'version_id' => $version->id,
            'quote' => $match->selector->exact,
            'prefix' => $match->selector->prefix,
            'suffix' => $match->selector->suffix,
            'offset_start' => $match->start,
            'offset_end' => $match->end,
            'anchor_status' => AnchorStatus::Anchored,
        ] : [
            'version_id' => $version->id,
            'anchor_status' => AnchorStatus::Orphaned,
        ])->save();

        return $match !== null;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<PageComment>
     */
    private function openQuoted(Page $page): \Illuminate\Database\Eloquent\Builder
    {
        return PageComment::query()->where('page_id', $page->id)->whereNull('parent_id')->whereNull('resolved_at')->whereNotNull('quote');
    }

    private function root(PageComment $comment): PageComment
    {
        if ($comment->parent_id === null) {
            return $comment;
        }

        return PageComment::query()->findOrFail($comment->parent_id);
    }

    private function currentVersion(Page $page): ?PageVersion
    {
        if ($page->trashed()) {
            throw new WikiException('Страница в корзине');
        }

        return $page->current_version_id === null ? null : PageVersion::query()->find($page->current_version_id);
    }

    private static function body(string $body): string
    {
        $body = trim($body);
        if ($body === '') {
            throw new WikiException('Напишите текст комментария');
        }
        if (mb_strlen($body) > self::MAX_BODY) {
            throw new WikiException('Комментарий длиннее :max символов', ['max' => self::MAX_BODY]);
        }

        return $body;
    }
}
