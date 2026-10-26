<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable published state of a page. Rows are only ever inserted.
 *
 * @property int $id
 * @property int $page_id
 * @property int $number
 * @property string $title
 * @property string $body
 * @property string $hash
 * @property string|null $author_id
 * @property string $message
 * @property CarbonInterface|null $created_at
 * @property-read Page $page
 */
class PageVersion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'wiki_page_versions';

    protected $guarded = ['id'];

    protected $casts = [
        'page_id' => 'integer',
        'number' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new \LogicException('Page versions are immutable.');
        });
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id')->withTrashed();
    }

    public static function hashOf(string $body): string
    {
        return hash('sha256', $body);
    }
}
