<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdmin\Admin;
use Dskripchenko\LaravelAdminWiki\AdminWikiPlugin;
use Dskripchenko\LaravelAdminWiki\Panel\Resources\SpaceResource;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiPageScreen;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Support\Facades\Schema;

final class PluginRegistrationTest extends TestCase
{
    public function test_the_plugin_registers_its_resource_screens_and_permissions(): void
    {
        $this->assertContains(AdminWikiPlugin::class, (array) config('admin.plugins'));

        $admin = $this->app->make(Admin::class);
        $this->assertContains(SpaceResource::class, $admin->getResources());
        $this->assertContains(WikiPageScreen::class, $admin->getScreens());
        foreach ([Permissions::VIEW, Permissions::EDIT, Permissions::MANAGE, Permissions::SPACES.'.view'] as $key) {
            $this->assertTrue($admin->getPermissionRegistry()->knows($key), $key);
        }
        $this->assertNotSame('', (new AdminWikiPlugin)->version());
    }

    public function test_the_migrations_ran(): void
    {
        foreach (['wiki_spaces', 'wiki_pages', 'wiki_page_versions', 'wiki_page_drafts', 'wiki_page_labels', 'wiki_favourites', 'wiki_watches', 'wiki_page_views'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_the_captions_are_translated(): void
    {
        $this->app->setLocale('en');
        $this->assertSame('Spaces', SpaceResource::label());
        $this->app->setLocale('ru');
        $this->assertSame('Пространства', SpaceResource::label());
    }
}
