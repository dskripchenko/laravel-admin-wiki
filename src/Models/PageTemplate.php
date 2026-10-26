<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A page template: global (no space) or of one space.
 *
 * @property int $id
 * @property int|null $space_id
 * @property string $name
 * @property string|null $description
 * @property PageKind $kind
 * @property string $title
 * @property string $body
 * @property string|null $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Space|null $space
 */
class PageTemplate extends Model
{
    protected $table = 'wiki_templates';

    protected $guarded = ['id'];

    protected $attributes = [
        'kind' => 'markdown',
        'title' => '{{title}}',
    ];

    protected $casts = [
        'space_id' => 'integer',
        'kind' => PageKind::class,
    ];

    /** @return BelongsTo<Space, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class, 'space_id');
    }
}
