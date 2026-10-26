<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\PageReview;
use Dskripchenko\LaravelAdminWiki\Models\PageReviewVote;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A reviewer approved or asked for changes.
 */
final class ReviewVoteCast implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly PageReview $review,
        public readonly PageReviewVote $vote,
    ) {}
}
