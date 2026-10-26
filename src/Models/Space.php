<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewRule;
use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property SpaceType $type
 * @property string|null $description
 * @property int|null $home_page_id
 * @property string|null $owner_id
 * @property CarbonInterface|null $archived_at
 * @property bool $review_required
 * @property ReviewRule $review_rule
 * @property int|null $freshness_days
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property-read Page|null $homePage
 */
class Space extends Model
{
    use SoftDeletes;

    protected $table = 'wiki_spaces';

    protected $guarded = ['id'];

    protected $casts = [
        'type' => SpaceType::class,
        'home_page_id' => 'integer',
        'archived_at' => 'datetime',
        'review_required' => 'boolean',
        'review_rule' => ReviewRule::class,
        'freshness_days' => 'integer',
    ];

    protected $attributes = [
        'review_required' => false,
        'review_rule' => 'all',
    ];

    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'space_id');
    }

    /** @return BelongsTo<Page, $this> */
    public function homePage(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'home_page_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Spaces the user may see, filtered in SQL by the host's WikiAccess.
     *
     * @param  Builder<Space>  $query
     * @return Builder<Space>
     */
    public function scopeVisibleTo(Builder $query, ?Authenticatable $user): Builder
    {
        return app(WikiAccess::class)->scopeVisibleSpaces($query, $user);
    }

    public static function findByKey(string $key): ?self
    {
        return static::query()->where('key', strtoupper($key))->first();
    }
}
