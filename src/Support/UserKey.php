<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The string id the pack stores for a user.
 */
final class UserKey
{
    public static function of(?Authenticatable $user): ?string
    {
        if ($user === null) {
            return null;
        }
        $id = $user->getAuthIdentifier();

        return is_scalar($id) ? (string) $id : null;
    }
}
