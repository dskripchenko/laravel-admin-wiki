<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * The last time a user opened a page; one row per user and page.
 *
 * @property int $id
 * @property string $user_id
 * @property int $page_id
 * @property CarbonInterface $viewed_at
 */
class PageView extends Model
{
    public $timestamps = false;

    protected $table = 'wiki_page_views';

    protected $guarded = ['id'];

    protected $casts = [
        'page_id' => 'integer',
        'viewed_at' => 'datetime',
    ];
}
