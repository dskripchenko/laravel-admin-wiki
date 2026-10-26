<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A page (with its subtree) got a new parent, position or space.
 * `$pageIds` lists the page and all its descendants: their breadcrumbs, and
 * on a space change their space, changed too.
 */
final class PageMoved implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $pageIds
     */
    public function __construct(
        public readonly Page $page,
        public readonly int $fromSpaceId,
        public readonly ?int $fromParentId,
        public readonly array $pageIds,
        public readonly ?string $userId,
    ) {}
}
