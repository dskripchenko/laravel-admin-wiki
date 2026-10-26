<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's unpublished edit of a page; one per page and user.
 *
 * @property int $id
 * @property int $page_id
 * @property string $user_id
 * @property int|null $base_version_id
 * @property string $title
 * @property string $body
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PageDraft extends Model
{
    protected $table = 'wiki_page_drafts';

    protected $guarded = ['id'];

    protected $casts = [
        'page_id' => 'integer',
        'base_version_id' => 'integer',
    ];

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id');
    }
}
