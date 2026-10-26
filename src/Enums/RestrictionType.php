<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

enum RestrictionType: string
{
    /** Who may see the page; descendants inherit it. */
    case View = 'view';

    /** Who may change the page itself; not inherited. */
    case Edit = 'edit';
}
