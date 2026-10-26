<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $user_id
 * @property int $page_id
 * @property CarbonInterface|null $created_at
 */
class Favourite extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'wiki_favourites';

    protected $guarded = ['id'];

    protected $casts = ['page_id' => 'integer'];
}
