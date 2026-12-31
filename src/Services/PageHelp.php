<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdmin\Permission\PermissionCheck;
use Dskripchenko\LaravelAdminWiki\Access\PageAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\PageUrlGenerator;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\HelpText;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Pages as the help of panel screens.
 *
 * A page names the screen it explains by its help key: `r/{slug}` for a
 * resource, `screens/{key}`, `settings/{slug}`, or `dashboard` for the home
 * page. The key of a page is unique, and the mascot (or any other client)
 * asks for the card of a key. Nothing is cached: the card follows the current
 * version, and the access is checked on every call, the same way the screens
 * of the wiki check it (the space through WikiAccess, then the restrictions of
 * the page).
 */
class PageHelp
{
    public const KEY_PATTERN = '/^(?:dashboard|(?:r|screens|settings)\/[A-Za-z0-9][A-Za-z0-9_.-]{0,62})$/D';

    /** The most keys `keys()` returns. */
    public const MAX_KEYS = 200;

    /** The longest text of a card, in characters. */
    public const TEXT_LIMIT = 280;

    public function __construct(
        private readonly PageAccess $access,
        private readonly PageUrlGenerator $urls,
    ) {}

    public static function isKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /**
     * Sets or clears (null or an empty string) the help key of a page.
     *
     * @throws WikiException
     */
    public function assign(Page $page, ?string $key): ?string
    {
        if ($page->trashed()) {
            throw new WikiException('Страница в корзине');
        }
        $key = trim((string) $key);
        if ($key === '') {
            $key = null;
        } elseif (! self::isKey($key)) {
            throw new WikiException('Ключ подсказки: r/ключ ресурса, screens/ключ экрана, settings/группа или dashboard');
        }
        if ($key !== null && Page::withTrashed()->where('help_key', $key)->whereKeyNot($page->id)->exists()) {
            throw new WikiException('Ключ :key уже занят другой страницей', ['key' => $key]);
        }

        try {
            $page->forceFill(['help_key' => $key])->save();
        } catch (UniqueConstraintViolationException) {
            throw new WikiException('Ключ :key уже занят другой страницей', ['key' => (string) $key]);
        }

        return $key;
    }

    /**
     * The keys that have a card for the user, in order, at most MAX_KEYS.
     *
     * @return list<string>
     */
    public function keys(?Authenticatable $user, int $limit = self::MAX_KEYS): array
    {
        if ($user === null || ! PermissionCheck::allows(Permissions::VIEW, $user)) {
            return [];
        }

        return Cast::strings($this->readable($user)->whereNotNull('wiki_pages.help_key')
            ->orderBy('wiki_pages.help_key')->limit(min($limit, self::MAX_KEYS))->pluck('wiki_pages.help_key'));
    }

    /**
     * The card of a key, or null when there is no page for it or the user may
     * not read it. The two cases are not told apart.
     *
     * @return array{title: string, text: string, url: string}|null
     */
    public function hint(string $key, ?Authenticatable $user): ?array
    {
        if ($user === null || ! self::isKey($key) || ! PermissionCheck::allows(Permissions::VIEW, $user)) {
            return null;
        }
        $page = $this->readable($user)->with(['space', 'currentVersion'])->where('wiki_pages.help_key', $key)->first();
        if (! $page instanceof Page || ! $this->access->canView($user, $page)) {
            return null;
        }

        return [
            'title' => $page->title,
            'text' => $page->kind === PageKind::OpenApi ? '' : HelpText::firstParagraph($page->body(), self::TEXT_LIMIT),
            'url' => $this->urls->page($page->space->key, $page->slug),
        ];
    }

    /**
     * @return Builder<Page>
     */
    private function readable(Authenticatable $user): Builder
    {
        return Page::query()->visibleTo($user)->approved()->whereNull('wiki_pages.archived_at');
    }
}
