<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A page and its subtree went to the trash. `$pageIds` lists every page of
 * the batch.
 */
final class PageDeleted implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $pageIds
     */
    public function __construct(
        public readonly Page $page,
        public readonly array $pageIds,
        public readonly ?string $userId,
    ) {}
}
