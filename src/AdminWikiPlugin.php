<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki;

use Composer\InstalledVersions;
use Dskripchenko\LaravelAdmin\Admin;
use Dskripchenko\LaravelAdmin\Permission\ItemPermission;
use Dskripchenko\LaravelAdmin\Plugin\AdminPlugin;
use Dskripchenko\LaravelAdminWiki\Panel\Resources\SpaceResource;
use Dskripchenko\LaravelAdminWiki\Panel\Resources\TemplateResource;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiDiffScreen;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiHomeScreen;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiPageScreen;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiSpaceScreen;
use Dskripchenko\LaravelAdminWiki\Support\WikiSearch;

final class AdminWikiPlugin implements AdminPlugin
{
    public function name(): string
    {
        return 'wiki';
    }

    public function version(): string
    {
        return InstalledVersions::getPrettyVersion('dskripchenko/laravel-admin-wiki') ?? 'dev';
    }

    public function register(): void {}

    public function boot(Admin $admin): void
    {
        $admin->resources([SpaceResource::class, TemplateResource::class]);
        $admin->screen([WikiHomeScreen::class, WikiSpaceScreen::class, WikiPageScreen::class, WikiDiffScreen::class]);

        if ((bool) config('admin-wiki.search', true)) {
            $admin->searchProviders([WikiSearch::provider()]);
        }

        // The space, page and diff screens are reached by links with a query
        // string; alone in the sidebar they would open empty.
        $admin->menu()
            ->hideAuto(WikiSpaceScreen::slug())
            ->hideAuto(WikiPageScreen::slug())
            ->hideAuto(WikiDiffScreen::slug());

        // Source strings: core translates them per request.
        $admin->permissions(ItemPermission::group('Вики')
            ->addPermission(Permissions::VIEW, 'Вики: просмотр страниц')
            ->addPermission(Permissions::EDIT, 'Вики: правка страниц')
            ->addPermission(Permissions::MANAGE, 'Вики: управление пространствами')
            ->addPermission(Permissions::SPACES.'.view', 'Вики: список пространств')
            ->addPermission(Permissions::SPACES.'.create', 'Вики: создание пространств')
            ->addPermission(Permissions::SPACES.'.update', 'Вики: изменение пространств')
            ->addPermission(Permissions::SPACES.'.delete', 'Вики: удаление пространств')
            ->addPermission(Permissions::TEMPLATES.'.view', 'Вики: шаблоны страниц')
            ->addPermission(Permissions::TEMPLATES.'.create', 'Вики: создание шаблонов')
            ->addPermission(Permissions::TEMPLATES.'.update', 'Вики: изменение шаблонов')
            ->addPermission(Permissions::TEMPLATES.'.delete', 'Вики: удаление шаблонов'));
    }
}
