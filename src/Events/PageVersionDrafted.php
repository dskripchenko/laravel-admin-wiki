<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * An edit of a page in a space that requires review was written as the
 * version waiting for approval; the published version stays current.
 * Indexers should not pick it up — PageVersionPublished follows on
 * approval.
 */
final class PageVersionDrafted implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly Page $page,
        public readonly PageVersion $version,
        public readonly ?string $userId,
    ) {}
}
