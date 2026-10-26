<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewRule;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A request to approve one version of a page.
 *
 * @property int $id
 * @property int $page_id
 * @property int $version_id
 * @property ReviewStatus $status
 * @property ReviewRule $rule
 * @property string|null $requested_by
 * @property string|null $message
 * @property CarbonInterface|null $decided_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Page $page
 * @property-read PageVersion $version
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PageReviewVote> $votes
 */
class PageReview extends Model
{
    protected $table = 'wiki_page_reviews';

    protected $guarded = ['id'];

    protected $casts = [
        'page_id' => 'integer',
        'version_id' => 'integer',
        'status' => ReviewStatus::class,
        'rule' => ReviewRule::class,
        'decided_at' => 'datetime',
    ];

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id')->withTrashed();
    }

    /** @return BelongsTo<PageVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(PageVersion::class, 'version_id');
    }

    /** @return HasMany<PageReviewVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(PageReviewVote::class, 'review_id')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->status === ReviewStatus::Open;
    }
}
