<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\PostgresConnection;

/**
 * The pages that hold the words of a question, best first: a word in the
 * title counts twice, a word in the current version once. The caller hands
 * over the pages a person may read, and this only ranks them.
 */
final class PassageSearch
{
    /**
     * @param  Builder<Page>  $readable
     * @param  non-empty-list<string>  $words
     * @return Collection<int, Page>
     */
    public static function rank(Builder $readable, array $words, int $limit): Collection
    {
        $grammar = $readable->getQuery()->getGrammar();
        $operator = $readable->getConnection() instanceof PostgresConnection ? 'ilike' : 'like';
        $title = $grammar->wrap('wiki_pages.title');
        $body = $grammar->wrap('wiki_page_versions.body');
        $versions = $grammar->wrap('wiki_page_versions');
        $versionId = $grammar->wrap('wiki_page_versions.id');
        $current = $grammar->wrap('wiki_pages.current_version_id');

        $parts = [];
        $bindings = [];
        foreach ($words as $word) {
            // `!` is the escape character: the one every database accepts as such.
            $needle = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
            $parts[] = 'case when '.$title.' '.$operator." ? escape '!' then 2 else 0 end";
            $parts[] = 'case when exists (select 1 from '.$versions.' where '.$versionId.' = '.$current
                .' and '.$body.' '.$operator." ? escape '!') then 1 else 0 end";
            array_push($bindings, $needle, $needle);
        }
        $score = '('.implode(' + ', $parts).')';

        return $readable->select('wiki_pages.*')
            ->selectRaw($score.' as passage_score', $bindings)
            ->whereRaw($score.' > 0', $bindings)
            ->orderByDesc('passage_score')
            ->orderBy('wiki_pages.title')
            ->limit($limit)
            ->get();
    }
}
