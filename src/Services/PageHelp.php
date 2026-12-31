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
use Dskripchenko\LaravelAdminWiki\Support\PassageSearch;
use Dskripchenko\LaravelAdminWiki\Support\QuestionWords;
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

    /** The longest excerpt of a page for an answer, in characters. */
    public const PASSAGE_LIMIT = 1200;

    /** The most excerpts `passages()` returns. */
    public const MAX_PASSAGES = 10;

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
     * Excerpts of the pages that hold the words of a question, for an answer
     * made from the documentation: the best match first, at most `$limit`
     * (and MAX_PASSAGES). Each is the title, a stretch of the current
     * version as plain text (PASSAGE_LIMIT characters at most, around the
     * first word found) and the address.
     *
     * The words of a question are searched in the pages the person reads on
     * the screens of the wiki, the way `hint()` reads them: approved, not
     * archived, not in the trash, in a space they may see and not hidden by a
     * restriction, and only with the permission to open the wiki. An edit
     * waiting for approval is not in the excerpt. OpenAPI pages are left out:
     * a specification is not text to answer from. Nothing is cached.
     *
     * The search is by words, not by meaning: a question that shares no word
     * with the pages finds nothing.
     *
     * @return list<array{title: string, text: string, url: string}>
     */
    public function passages(string $question, ?Authenticatable $user, int $limit = 5): array
    {
        $limit = max(0, min($limit, self::MAX_PASSAGES));
        $words = QuestionWords::of($question);
        if ($limit === 0 || $words === [] || $user === null || ! PermissionCheck::allows(Permissions::VIEW, $user)) {
            return [];
        }

        $readable = $this->readable($user)->with(['space', 'currentVersion'])
            ->where('wiki_pages.kind', '!=', PageKind::OpenApi->value);

        $passages = [];
        // More than asked for: the rule of a host may still turn a page away.
        foreach (PassageSearch::rank($readable, $words, $limit * 3) as $page) {
            if (! $this->access->canView($user, $page)) {
                continue;
            }
            $text = HelpText::plain($page->body());
            if ($text === '') {
                continue;
            }
            $passages[] = [
                'title' => $page->title,
                'text' => HelpText::around($text, self::firstMatch($text, $words), self::PASSAGE_LIMIT),
                'url' => $this->urls->page($page->space->key, $page->slug),
            ];
            if (count($passages) === $limit) {
                break;
            }
        }

        return $passages;
    }

    /**
     * @param  list<string>  $words
     */
    private static function firstMatch(string $text, array $words): ?int
    {
        $first = null;
        foreach ($words as $word) {
            $at = mb_stripos($text, $word);
            if ($at !== false && ($first === null || $at < $first)) {
                $first = $at;
            }
        }

        return $first;
    }

    /**
     * @return Builder<Page>
     */
    private function readable(Authenticatable $user): Builder
    {
        return Page::query()->visibleTo($user)->approved()->whereNull('wiki_pages.archived_at');
    }
}
