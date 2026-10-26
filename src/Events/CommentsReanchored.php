<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * The open threads of a page were carried over to a new current version.
 * `$orphanedIds` lists the threads whose quote is gone — their authors may
 * want to know.
 */
final class CommentsReanchored implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $anchoredIds
     * @param  list<int>  $orphanedIds
     */
    public function __construct(
        public readonly Page $page,
        public readonly PageVersion $version,
        public readonly array $anchoredIds,
        public readonly array $orphanedIds,
    ) {}
}
