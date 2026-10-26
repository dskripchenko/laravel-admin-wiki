<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\PageComment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A thread was started or a reply was added (`$comment->parent_id` set).
 */
final class PageCommentAdded implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly PageComment $comment,
    ) {}
}
