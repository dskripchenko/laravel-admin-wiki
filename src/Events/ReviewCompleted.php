<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\PageReview;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A review reached its outcome: `approved` (the rule is met) or
 * `changes_requested`. With `admin-wiki.review.auto_publish` off, an
 * approved version waits for PageReviews::publishApproved() — the hook for
 * a process engine that decides when to publish.
 */
final class ReviewCompleted implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly PageReview $review,
        public readonly bool $published,
    ) {}
}
