<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

use Dskripchenko\LaravelAdmin\Support\SearchProvider;
use Dskripchenko\LaravelAdminWiki\Contracts\PageUrlGenerator;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Support\Facades\DB;

/**
 * The group "Wiki" of the ⌘K palette: pages by their title, then by their
 * text. A person finds what the screens of the wiki would show them
 * (Page::visibleTo(): the space through WikiAccess, minus the pages their
 * restrictions hide), only approved pages that are not archived, and only
 * with the panel permission to open the wiki.
 */
final class WikiSearch
{
    public const KEY = 'wiki';

    /** Shorter queries match too much to be worth a scan of the texts. */
    private const MIN_TEXT_QUERY = 3;

    private const LIMIT = 5;

    public static function provider(): SearchProvider
    {
        return SearchProvider::make(self::KEY, 'Вики')
            ->icon('book-open')
            ->permission(Permissions::VIEW)
            ->limit(self::LIMIT)
            ->using(static fn (string $query, ?object $user): array => self::search($query, $user));
    }

    /**
     * @return list<array{id: int, title: string, subtitle: string, url: string}>
     */
    public static function search(string $query, ?object $user): array
    {
        $query = trim($query);
        if (! $user instanceof Authenticatable || mb_strlen($query) < 2) {
            return [];
        }

        // One more than shown, for the palette's "and more".
        $want = self::LIMIT + 1;
        $pages = self::matching($user, $query, 'title')->orderBy('wiki_pages.title')->limit($want)->get()->all();
        if (count($pages) < $want && mb_strlen($query) >= self::MIN_TEXT_QUERY) {
            $found = array_map(static fn (Page $page): int => $page->id, $pages);
            $more = self::matching($user, $query, 'body')->whereNotIn('wiki_pages.id', $found)
                ->orderBy('wiki_pages.title')->limit($want - count($pages))->get()->all();
            $pages = [...$pages, ...$more];
        }

        $urls = app(PageUrlGenerator::class);

        return array_values(array_map(static fn (Page $page): array => [
            'id' => $page->id,
            'title' => $page->title,
            'subtitle' => $page->space->name,
            'url' => PanelUrls::withoutPrefix($urls->page($page->space->key, $page->slug)),
        ], $pages));
    }

    /**
     * @param  'title'|'body'  $column
     * @return Builder<Page>
     */
    private static function matching(Authenticatable $user, string $query, string $column): Builder
    {
        $pages = Page::query()->visibleTo($user)->approved()->whereNull('wiki_pages.archived_at')->with('space');
        $operator = $pages->getConnection() instanceof PostgresConnection ? 'ilike' : 'like';
        // `!` is the escape character: the one every database accepts as such.
        $needle = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query).'%';

        if ($column === 'title') {
            return $pages->whereRaw(self::like($pages->getQuery()->getGrammar(), 'wiki_pages.title', $operator), [$needle]);
        }

        // The current version only: older ones are history, not what the page says.
        return $pages->whereExists(static function (\Illuminate\Database\Query\Builder $versions) use ($operator, $needle): void {
            $versions->from('wiki_page_versions')
                ->whereColumn('wiki_page_versions.id', 'wiki_pages.current_version_id')
                ->whereRaw(self::like($versions->getGrammar(), 'wiki_page_versions.body', $operator), [$needle]);
        });
    }

    /**
     * `column LIKE ? ESCAPE '!'`: the operator and the column are ours, the
     * needle is a binding.
     */
    private static function like(Grammar $grammar, string $column, string $operator): Expression
    {
        // The column and the operator are fixed by this class, which PHPStan cannot see through a concatenation.
        // @phpstan-ignore argument.type
        return DB::raw($grammar->wrap($column).' '.$operator." ? escape '!'");
    }
}
