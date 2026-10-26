<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Content\ContentValidator;
use Dskripchenko\LaravelAdminWiki\Diff\Differ;
use Dskripchenko\LaravelAdminWiki\Diff\DiffResult;
use Dskripchenko\LaravelAdminWiki\Diff\ThreeWayMerge;
use Dskripchenko\LaravelAdminWiki\Events\PageVersionPublished;
use Dskripchenko\LaravelAdminWiki\Exceptions\EditConflict;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageDraft;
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
        $title = self::title($title ?? $page->title);

        return DB::transaction(function () use ($page, $body, $title, $baseVersionId, $user, $message, $keepDraft): PublishResult {
            // Serialises concurrent publishes of one page where the database
            // supports row locks; the unique (page_id, number) index is the
            // backstop elsewhere.
            $locked = Page::query()->whereKey($page->id)->lockForUpdate()->firstOrFail();
            $current = $locked->current_version_id === null ? null : PageVersion::query()->find($locked->current_version_id);

            $merged = false;
            if ($baseVersionId !== null && $current !== null && $baseVersionId !== $current->id) {
                $base = PageVersion::query()->where('page_id', $page->id)->find($baseVersionId);
                if ($base === null) {
                    throw new WikiException('Базовая версия не найдена');
                }
                $merge = $this->merger->merge($base->body, $body, $current->body, (string) __('ваша правка'), (string) __('версия :number', ['number' => $current->number]));
                if (! $merge->isClean()) {
                    throw new EditConflict($page, $base, $current, $body, $merge);
                }
                $body = $merge->text;
                $merged = true;
                // The title merges like a one-line text.
                if ($title === $base->title) {
                    $title = $current->title;
                }
            }

            if ($current !== null && $current->body === $body && $current->title === $title) {
                if (! $keepDraft) {
                    $this->deleteDraft($page, $user);
                }

                return new PublishResult($current, false, $merged);
            }

            $version = $this->append($locked, $title, $body, $user, $message);
            $page->setRawAttributes($locked->getAttributes(), true);
            $page->setRelation('currentVersion', $version);
            if (! $keepDraft) {
                $this->deleteDraft($page, $user);
            }

            return new PublishResult($version, true, $merged);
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
     * transaction.
     */
    public function append(Page $page, string $title, string $body, ?Authenticatable $user, string $message): PageVersion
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

        $page->forceFill([
            'current_version_id' => $version->id,
            'title' => $title,
            'updated_by' => UserKey::of($user),
        ])->save();
        $page->setRelation('currentVersion', $version);
        // Inside the publishing transaction: the comments move with the text
        // or are orphaned atomically with the new version.
        $this->comments->reanchor($page, $version);

        $this->events->dispatch(new PageVersionPublished($page, $version, UserKey::of($user)));

        return $version;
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
