<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Anchoring\TextQuoteSelector;
use Dskripchenko\LaravelAdminWiki\Enums\AnchorStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A comment. A thread is a root comment (no parent) carrying the anchor and
 * the resolved flag; replies point at the root.
 *
 * @property int $id
 * @property int $page_id
 * @property int|null $parent_id
 * @property int|null $version_id
 * @property string|null $author_id
 * @property string $body
 * @property string|null $quote
 * @property string|null $prefix
 * @property string|null $suffix
 * @property int|null $offset_start
 * @property int|null $offset_end
 * @property AnchorStatus|null $anchor_status
 * @property CarbonInterface|null $resolved_at
 * @property string|null $resolved_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Page $page
 */
class PageComment extends Model
{
    protected $table = 'wiki_page_comments';

    protected $guarded = ['id'];

    protected $casts = [
        'page_id' => 'integer',
        'parent_id' => 'integer',
        'version_id' => 'integer',
        'offset_start' => 'integer',
        'offset_end' => 'integer',
        'anchor_status' => AnchorStatus::class,
        'resolved_at' => 'datetime',
    ];

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id')->withTrashed();
    }

    /** @return HasMany<PageComment, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function isThread(): bool
    {
        return $this->parent_id === null;
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }

    public function selector(): ?TextQuoteSelector
    {
        if ($this->quote === null || $this->quote === '') {
            return null;
        }

        return new TextQuoteSelector($this->quote, (string) $this->prefix, (string) $this->suffix, $this->offset_start);
    }
}
