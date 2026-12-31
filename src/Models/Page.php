<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $space_id
 * @property int|null $parent_id
 * @property int $position
 * @property PageKind $kind
 * @property string $title
 * @property string $slug
 * @property int|null $current_version_id
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property CarbonInterface|null $archived_at
 * @property string|null $trash_batch
 * @property PageStatus $status
 * @property int|null $pending_version_id
 * @property CarbonInterface|null $verified_at
 * @property string|null $help_key
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property-read Space $space
 * @property-read Page|null $parent
 * @property-read PageVersion|null $currentVersion
 * @property-read PageVersion|null $pendingVersion
 */
class Page extends Model
{
    use SoftDeletes;

    protected $table = 'wiki_pages';

    protected $guarded = ['id'];

    protected $casts = [
        'space_id' => 'integer',
        'parent_id' => 'integer',
        'position' => 'integer',
        'current_version_id' => 'integer',
        'kind' => PageKind::class,
        'archived_at' => 'datetime',
        'status' => PageStatus::class,
        'pending_version_id' => 'integer',
        'verified_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'published',
    ];

    /** @return BelongsTo<Space, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class, 'space_id')->withTrashed();
    }

    /** @return BelongsTo<Page, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Page, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<PageVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class, 'page_id')->orderByDesc('number');
    }

    /** @return BelongsTo<PageVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(PageVersion::class, 'current_version_id');
    }

    /**
     * The version waiting for approval, when the space requires review.
     *
     * @return BelongsTo<PageVersion, $this>
     */
    public function pendingVersion(): BelongsTo
    {
        return $this->belongsTo(PageVersion::class, 'pending_version_id');
    }

    /** @return HasMany<PageLabel, $this> */
    public function labels(): HasMany
    {
        return $this->hasMany(PageLabel::class, 'page_id')->orderBy('label');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * The body of the current version; empty for a page without one.
     */
    public function body(): string
    {
        return $this->currentVersion->body ?? '';
    }

    /**
     * Pages whose current version somebody approved: the space needs no
     * review, or the page passed it once (an edit waiting for approval does
     * not take that back). What a reader may be told, as opposed to a first
     * draft still under review.
     *
     * @param  Builder<Page>  $query
     * @return Builder<Page>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->whereNotNull($query->qualifyColumn('current_version_id'))
            ->where(static function (Builder $q): void {
                $q->whereIn($q->qualifyColumn('status'), [PageStatus::Published->value, PageStatus::Outdated->value])
                    ->orWhereNotNull($q->qualifyColumn('pending_version_id'));
            });
    }

    /**
     * Pages in the spaces the user may see, minus the pages their view
     * restrictions hide. A subquery and a `NOT IN` list, so the filter stays
     * in SQL and composes with pagination.
     *
     * @param  Builder<Page>  $query
     * @return Builder<Page>
     */
    public function scopeVisibleTo(Builder $query, ?Authenticatable $user): Builder
    {
        $query->whereIn($query->qualifyColumn('space_id'), Space::query()->visibleTo($user)->select('id'));
        $hidden = app(PageRestrictions::class)->hiddenPageIds($user);

        return $hidden === [] ? $query : $query->whereNotIn($query->qualifyColumn('id'), $hidden);
    }
}
