<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewDecision;
use Illuminate\Database\Eloquent\Model;

/**
 * One reviewer's say on a review.
 *
 * @property int $id
 * @property int $review_id
 * @property string $reviewer_id
 * @property ReviewDecision $decision
 * @property string|null $note
 * @property CarbonInterface|null $decided_at
 */
class PageReviewVote extends Model
{
    public $timestamps = false;

    protected $table = 'wiki_page_review_votes';

    protected $guarded = ['id'];

    protected $casts = [
        'review_id' => 'integer',
        'decision' => ReviewDecision::class,
        'decided_at' => 'datetime',
    ];
}
