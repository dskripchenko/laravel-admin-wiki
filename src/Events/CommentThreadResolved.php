<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\PageComment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A comment thread was resolved (`$resolved` true) or reopened.
 */
final class CommentThreadResolved implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly PageComment $thread,
        public readonly bool $resolved,
        public readonly ?string $userId,
    ) {}
}
