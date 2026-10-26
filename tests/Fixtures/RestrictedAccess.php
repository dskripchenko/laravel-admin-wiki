<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Fixtures;

use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Spaces of type `personal` are visible only to their owner; `global`
 * spaces are read-only for everybody.
 */
final class RestrictedAccess implements WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool
    {
        return $space->type->value !== 'personal' || ($user !== null && (string) $user->getAuthIdentifier() === $space->owner_id);
    }

    public function canEdit(?Authenticatable $user, Space|Page $target): bool
    {
        $space = $target instanceof Page ? $target->space : $target;

        return $user !== null && $this->canView($user, $space) && $space->type->value !== 'global';
    }

    public function canAdminister(?Authenticatable $user, Space $space): bool
    {
        return $user !== null && (string) $user->getAuthIdentifier() === $space->owner_id;
    }

    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder
    {
        return $query->where(function (Builder $q) use ($user): void {
            $q->where('type', '!=', 'personal');
            if ($user !== null) {
                $q->orWhere('owner_id', (string) $user->getAuthIdentifier());
            }
        });
    }
}
