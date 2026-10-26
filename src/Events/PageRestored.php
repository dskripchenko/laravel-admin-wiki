<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A page and the subtree trashed with it came back from the trash.
 */
final class PageRestored implements ShouldDispatchAfterCommit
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
