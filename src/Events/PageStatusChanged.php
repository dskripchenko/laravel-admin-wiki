<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * The page's review status moved: draft, in_review, published, outdated.
 * The one event a process engine needs to follow a page.
 */
final class PageStatusChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly Page $page,
        public readonly PageStatus $from,
        public readonly PageStatus $to,
        public readonly ?string $userId,
    ) {}
}
