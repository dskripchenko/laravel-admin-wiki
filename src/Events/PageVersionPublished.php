<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A new version became current: a page was created, edited, restored to an
 * old version or copied. Dispatched after the surrounding transaction
 * commits, so an indexer never sees a version that was rolled back.
 */
final class PageVersionPublished implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly Page $page,
        public readonly PageVersion $version,
        public readonly ?string $userId,
    ) {}
}
