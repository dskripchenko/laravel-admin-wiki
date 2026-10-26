<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Illuminate\Database\Eloquent\Model;

/**
 * One subject (`user:<id>` or `group:<name>`) allowed to view or edit a
 * restricted page.
 *
 * @property int $id
 * @property int $page_id
 * @property RestrictionType $type
 * @property string $subject
 * @property CarbonInterface|null $created_at
 */
class PageRestriction extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'wiki_page_restrictions';

    protected $guarded = ['id'];

    protected $casts = [
        'page_id' => 'integer',
        'type' => RestrictionType::class,
    ];
}
