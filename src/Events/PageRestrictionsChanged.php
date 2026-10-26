<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A page's view or edit restriction changed. `$pageIds` lists the pages
 * whose visibility may have changed — the page and, for a view
 * restriction, its descendants — for a search index to refresh their
 * access data.
 */
final class PageRestrictionsChanged implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $pageIds
     * @param  list<string>  $subjects  the new list; empty when the restriction was lifted
     */
    public function __construct(
        public readonly Page $page,
        public readonly RestrictionType $type,
        public readonly array $subjects,
        public readonly array $pageIds,
        public readonly ?string $userId,
    ) {}
}
