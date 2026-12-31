<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

use Dskripchenko\LaravelAdminMascot\Facades\Mascot;
use Dskripchenko\LaravelAdminMascot\Menu\MascotItem;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiHomeScreen;
use Dskripchenko\LaravelAdminWiki\Permissions;

/**
 * A shortcut to the wiki in the menu of the mascot, when the mascot is
 * installed (dskripchenko/laravel-admin-mascot, a suggestion, never a
 * requirement). Without it nothing happens.
 */
final class MascotShortcut
{
    public const ID = 'wiki.home';

    public static function register(): void
    {
        if (! (bool) config('admin-wiki.mascot_menu', true) || ! class_exists(Mascot::class)) {
            return;
        }

        $path = trim(Cast::string(config('admin.path', 'admin')), '/');
        $prefix = $path === '' ? '' : '/'.$path;

        Mascot::menu()->add(
            MascotItem::make(self::ID, [
                'en' => 'Wiki',
                'ru' => 'Вики',
                'de' => 'Wiki',
                'zh' => 'Wiki',
            ])
                // The mascot links to a plain address, not to a route of the
                // panel, so the panel's own prefix goes in. A panel mounted at
                // the root has an empty one, and "//screens/..." would be
                // refused as a protocol-relative address.
                ->url($prefix.'/screens/'.WikiHomeScreen::slug())
                ->permission(Permissions::VIEW)
                ->order(20),
        );
    }
}
