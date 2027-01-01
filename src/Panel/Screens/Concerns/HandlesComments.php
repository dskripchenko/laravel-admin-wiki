<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns;

use Dskripchenko\LaravelAdmin\Action\Action;
use Dskripchenko\LaravelAdmin\Action\ModalAction;
use Dskripchenko\LaravelAdmin\Contracts\Renderable;
use Dskripchenko\LaravelAdmin\Field\Input;
use Dskripchenko\LaravelAdmin\Field\Select;
use Dskripchenko\LaravelAdmin\Field\Textarea;
use Dskripchenko\LaravelAdmin\Layout\Layout;
use Dskripchenko\LaravelAdmin\Resource\ActionFailedException;
use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageComment;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;
use Dskripchenko\LaravelAdminWiki\Services\CommentThreads;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Inline comments on the page screen: the threads with their quotes, the
 * orphaned ones apart, and start, reply, resolve and reopen.
 *
 * The quote is typed (or pasted) into a field: highlighting a range in the
 * rendered page needs range decorations in the editor and renderer, which
 * the panel does not have yet.
 */
trait HandlesComments
{
    /** @var array{anchored: list<PageComment>, page: list<PageComment>, orphaned: list<PageComment>, resolved: list<PageComment>}|null */
    private ?array $commentGroups = null;

    /** @var array<string, string>|null */
    private ?array $commentNames = null;

    /**
     * @return array{anchored: list<PageComment>, page: list<PageComment>, orphaned: list<PageComment>, resolved: list<PageComment>}
     */
    protected function commentGroups(Page $page): array
    {
        return $this->commentGroups ??= app(CommentThreads::class)->threads($page);
    }

    protected function openThreadCount(Page $page): int
    {
        $groups = $this->commentGroups($page);

        return count($groups['anchored']) + count($groups['page']) + count($groups['orphaned']);
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    protected function commentState(Page $page): array
    {
        $out = [];
        foreach ($this->commentGroups($page) as $group => $threads) {
            $out[$group] = array_map(fn (PageComment $thread): array => [
                'id' => $thread->id,
                'quote' => $thread->quote,
                'start' => $thread->offset_start,
                'end' => $thread->offset_end,
                'status' => $thread->anchor_status?->value,
                'author' => $this->commentAuthor($page, $thread),
                'created_at' => self::datetime($thread->created_at),
                'body' => $thread->body,
                'resolved_at' => self::datetime($thread->resolved_at),
                'replies' => array_values($thread->replies->map(fn (PageComment $reply): array => [
                    'id' => $reply->id,
                    'author' => $this->commentAuthor($page, $reply),
                    'created_at' => self::datetime($reply->created_at),
                    'body' => $reply->body,
                ])->all()),
            ], $threads);
        }

        return $out;
    }

    /**
     * @return list<Renderable>
     */
    protected function commentsTab(Page $page): array
    {
        $groups = $this->commentGroups($page);
        $out = [];
        foreach (['anchored' => null, 'page' => (string) __('К странице целиком'), 'orphaned' => null] as $group => $label) {
            if ($groups[$group] === []) {
                continue;
            }
            if ($group === 'orphaned') {
                $out[] = Layout::markdown('**'.__('Осиротевшие').'** — '.__('цитаты больше нет в текущей версии страницы.'));
            }
            $accordion = Layout::accordion()->multi();
            foreach ($groups[$group] as $thread) {
                $accordion->section($this->threadTitle($page, $thread, $label), [Layout::markdown($this->threadMarkdown($page, $thread))], $group !== 'orphaned');
            }
            $out[] = $accordion;
        }
        if ($groups['resolved'] !== []) {
            $out[] = Layout::markdown('**'.__('Закрытые обсуждения').'**');
            $accordion = Layout::accordion()->multi();
            foreach ($groups['resolved'] as $thread) {
                $accordion->section($this->threadTitle($page, $thread, $thread->quote === null ? (string) __('К странице целиком') : null), [Layout::markdown($this->threadMarkdown($page, $thread))]);
            }
            $out[] = $accordion;
        }

        return $out === [] ? [Layout::markdown(__('Комментариев нет.'))] : $out;
    }

    /**
     * "Comment" for the command bar.
     *
     * @return list<Action>
     */
    protected function commentAction(Page $page): array
    {
        return [
            ModalAction::make(__('Комментировать'))->withName('comment')->method('addComment')->icon('message-square')
                ->canSee($this->pageAccess()->canComment($this->user(), $page))->fields([
                    Textarea::make('comment_quote')->title(__('Цитата из текста страницы (пусто — комментарий ко всей странице)')),
                    Textarea::make('comment_body')->title(__('Комментарий'))->required(),
                ]),
        ];
    }

    /**
     * Reply, resolve and reopen, for the "More" menu.
     *
     * @return list<Action>
     */
    protected function threadActions(Page $page): array
    {
        $user = $this->user();
        $groups = $this->commentGroups($page);
        $open = [];
        $resolvable = [];
        foreach ([...$groups['anchored'], ...$groups['page'], ...$groups['orphaned']] as $thread) {
            $open[$thread->id] = $this->threadTitle($page, $thread, null);
            if ($this->mayResolve($user, $page, $thread)) {
                $resolvable[$thread->id] = $open[$thread->id];
            }
        }
        $reopenable = [];
        foreach ($groups['resolved'] as $thread) {
            if ($this->mayResolve($user, $page, $thread)) {
                $reopenable[$thread->id] = $this->threadTitle($page, $thread, null);
            }
        }
        $canComment = $this->pageAccess()->canComment($user, $page);

        return [
            ModalAction::make(__('Ответить в обсуждении'))->withName('reply_comment')->method('replyComment')
                ->canSee($canComment && $open !== [])->fields([
                    Select::make('thread_id')->title(__('Обсуждение'))->options($open)->required(),
                    Textarea::make('reply_body')->title(__('Ответ'))->required(),
                ]),
            ModalAction::make(__('Закрыть обсуждение'))->withName('resolve_comment')->method('resolveComment')
                ->canSee($resolvable !== [])->fields([
                    Select::make('thread_id')->title(__('Обсуждение'))->options($resolvable)->required(),
                ]),
            ModalAction::make(__('Открыть обсуждение снова'))->withName('reopen_comment')->method('reopenComment')
                ->canSee($reopenable !== [])->fields([
                    Select::make('thread_id')->title(__('Обсуждение'))->options($reopenable)->required(),
                    Input::make('reopen_reason')->title(__('Комментарий (необязательно)')),
                ]),
        ];
    }

    /**
     * Starts a discussion on the page.
     *
     * @input integer $page_id The page.
     * @input string $comment_body The text of the comment.
     * @input string ?$comment_quote The passage of the page it is about.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function addComment(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanComment($page);
        $thread = $this->attempt(fn () => app(CommentThreads::class)->start(
            $page,
            $user,
            Cast::string($state['comment_body'] ?? ''),
            Cast::string($state['comment_quote'] ?? ''),
        ));

        return ['message' => __('Комментарий добавлен'), 'refresh' => true, 'thread_id' => $thread->id];
    }

    /**
     * Answers in a discussion.
     *
     * @input integer $page_id The page.
     * @input integer $thread_id The discussion.
     * @input string $reply_body The text of the answer.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function replyComment(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanComment($page);
        $thread = $this->threadOf($page, $state);
        $this->attempt(fn () => app(CommentThreads::class)->reply($thread, $user, Cast::string($state['reply_body'] ?? '')));

        return ['message' => __('Ответ добавлен'), 'refresh' => true];
    }

    /**
     * Closes a discussion. Its author and the editors of the page may.
     *
     * @input integer $page_id The page.
     * @input integer $thread_id The discussion.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function resolveComment(array $state): array
    {
        $page = $this->pageOf($state);
        $thread = $this->threadOf($page, $state);
        $user = $this->assertMayResolve($page, $thread);
        app(CommentThreads::class)->resolve($thread, $user);

        return ['message' => __('Обсуждение закрыто'), 'refresh' => true];
    }

    /**
     * Opens a closed discussion again, with a reply when a reason is given.
     *
     * @input integer $page_id The page.
     * @input integer $thread_id The discussion.
     * @input string ?$reopen_reason Why, posted as a reply.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function reopenComment(array $state): array
    {
        $page = $this->pageOf($state);
        $thread = $this->threadOf($page, $state);
        $user = $this->assertMayResolve($page, $thread);
        $comments = app(CommentThreads::class);
        $comments->reopen($thread, $user);
        $reason = trim(Cast::string($state['reopen_reason'] ?? ''));
        if ($reason !== '') {
            $this->attempt(fn () => $comments->reply($thread, $user, $reason));
        }

        return ['message' => __('Обсуждение открыто снова'), 'refresh' => true];
    }

    /**
     * The author of a thread and the page's editors may resolve and reopen
     * it.
     */
    private function mayResolve(?Authenticatable $user, Page $page, PageComment $thread): bool
    {
        if ($user === null || ! $this->pageAccess()->canView($user, $page)) {
            return false;
        }

        return ($thread->author_id !== null && $thread->author_id === UserKey::of($user)) || $this->canEdit($page);
    }

    private function assertMayResolve(Page $page, PageComment $thread): Authenticatable
    {
        $user = $this->user();
        if ($user === null || ! $this->mayResolve($user, $page, $thread)) {
            throw new HttpException(403, (string) __('Закрыть обсуждение может его автор или редактор страницы'));
        }

        return $user;
    }

    private function assertCanComment(Page $page): Authenticatable
    {
        $user = $this->user();
        if ($user === null || ! $this->pageAccess()->canComment($user, $page)) {
            throw new HttpException(403, (string) __('Нет права комментировать эту страницу'));
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function threadOf(Page $page, array $state): PageComment
    {
        $id = Cast::nullableInt($state['thread_id'] ?? null);
        $thread = $id === null ? null : app(CommentThreads::class)->thread($page, $id);
        if ($thread === null) {
            throw new ActionFailedException(__('Обсуждение не найдено'));
        }

        return $thread;
    }

    private function threadTitle(Page $page, PageComment $thread, ?string $label): string
    {
        $about = $label ?? ($thread->quote === null ? (string) __('К странице целиком') : '«'.self::excerpt($thread->quote, 60).'»');

        return $about.' · '.$this->commentAuthor($page, $thread).' · '.__('ответов: :count', ['count' => $thread->replies->count()]);
    }

    private function threadMarkdown(Page $page, PageComment $thread): string
    {
        $lines = [];
        if ($thread->quote !== null) {
            foreach (preg_split('/\R/u', $thread->quote) ?: [] as $line) {
                $lines[] = '> '.$line;
            }
            $lines[] = '';
        }
        foreach ([$thread, ...$thread->replies->all()] as $comment) {
            $lines[] = '**'.Markdown::escape($this->commentAuthor($page, $comment)).'** · '.substr((string) self::datetime($comment->created_at), 0, 16);
            $lines[] = '';
            $lines[] = $comment->body;
            $lines[] = '';
        }
        if ($thread->resolved_at !== null) {
            $lines[] = '*'.__('Закрыто :date', ['date' => substr((string) self::datetime($thread->resolved_at), 0, 16)]).'*';
        }

        return implode("\n", $lines);
    }

    private function commentAuthor(Page $page, PageComment $comment): string
    {
        if ($this->commentNames === null) {
            $ids = [];
            foreach ($this->commentGroups($page) as $threads) {
                foreach ($threads as $thread) {
                    $ids[] = (string) $thread->author_id;
                    foreach ($thread->replies as $reply) {
                        $ids[] = (string) $reply->author_id;
                    }
                }
            }
            $this->commentNames = app(UserDirectory::class)->names(array_values(array_unique($ids)));
        }
        $id = (string) $comment->author_id;

        return $this->commentNames[$id] ?? ($id === '' ? (string) __('Аноним') : $id);
    }

    private static function excerpt(string $text, int $length): string
    {
        $text = Markdown::escape($text);

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1).'…' : $text;
    }
}
