<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Contracts;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Optional companion of WikiAccess: who may suggest edits and comment.
 *
 * Implement it on your WikiAccess class to decide yourself. Without it the
 * pack lets every signed-in user who may view a page (its space and its
 * restrictions) propose changes to it and comment on it. Either way the
 * pack checks viewing first: these methods can only narrow.
 */
interface ContributionAccess
{
    public function canPropose(?Authenticatable $user, Page $page): bool;

    public function canComment(?Authenticatable $user, Page $page): bool;
}
