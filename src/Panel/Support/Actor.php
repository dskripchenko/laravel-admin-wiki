<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Support;

use Dskripchenko\LaravelAdmin\Panel\Panels;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

/**
 * The signed-in panel user. The panel signs admins in with a guard of its
 * own, not the application's default one.
 */
final class Actor
{
    public static function user(): ?Authenticatable
    {
        try {
            $user = Auth::guard(Panels::currentGuard())->user();
        } catch (\Throwable) {
            return null;
        }

        return $user instanceof Authenticatable ? $user : null;
    }
}
