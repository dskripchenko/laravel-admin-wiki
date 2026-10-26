<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\PageReview;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A version was sent to its reviewers (`$review->votes` lists them).
 */
final class ReviewRequested implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly PageReview $review,
        public readonly ?string $userId,
    ) {}
}
