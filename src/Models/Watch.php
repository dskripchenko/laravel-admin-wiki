<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A user's subscription to a page or a whole space.
 *
 * @property int $id
 * @property string $user_id
 * @property string $target_type `page` or `space`
 * @property int $target_id
 * @property CarbonInterface|null $created_at
 */
class Watch extends Model
{
    public const PAGE = 'page';

    public const SPACE = 'space';

    public const UPDATED_AT = null;

    protected $table = 'wiki_watches';

    protected $guarded = ['id'];

    protected $casts = ['target_id' => 'integer'];
}
