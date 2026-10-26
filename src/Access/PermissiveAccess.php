<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Access;

use Dskripchenko\LaravelAdminWiki\Contracts\ContributionAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The standalone default: every signed-in user sees and edits every space.
 * Panel permissions (admin.wiki.*) still gate the screens and actions.
 * Anonymous callers may read but not change, propose or comment.
 */
class PermissiveAccess implements ContributionAccess, WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool
    {
        return true;
    }

    public function canEdit(?Authenticatable $user, Space|Page $target): bool
    {
        return $user !== null;
    }

    public function canAdminister(?Authenticatable $user, Space $space): bool
    {
        return $user !== null;
    }

    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder
    {
        return $query;
    }

    public function canPropose(?Authenticatable $user, Page $page): bool
    {
        return $user !== null;
    }

    public function canComment(?Authenticatable $user, Page $page): bool
    {
        return $user !== null;
    }
}
