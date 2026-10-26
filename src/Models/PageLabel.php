<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $page_id
 * @property string $label
 */
class PageLabel extends Model
{
    public $timestamps = false;

    protected $table = 'wiki_page_labels';

    protected $guarded = ['id'];

    protected $casts = ['page_id' => 'integer'];
}
