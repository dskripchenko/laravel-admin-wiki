<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiPageScreen;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiSpaceScreen;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Tests\Fixtures\RestrictedAccess;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;

/**
 * A screen method no action names — or one named only from a modal's
 * footer — is guarded by the screen's permission alone. Every changing
 * method must check the edit permission and WikiAccess itself.
 */
final class ScreenMethodGuardTest extends TestCase
{
    /** Methods a reader may call: personal state, navigation, proposals and comments (checked by their own rules). */
    private const READER = ['compare', 'toggleFavourite', 'toggleWatch', 'discardDraft', 'proposeChange', 'addComment', 'replyComment', 'resolveComment', 'reopenComment', 'approveReview', 'requestChanges',
        // Read-only; reserved by laravel-admin from the release that brings it.
        'translatesName'];

    protected function defineAdditionalEnvironment($app): void
    {
        $app['config']->set('admin-wiki.access', RestrictedAccess::class);
    }

    public function test_every_changing_method_is_refused_to_a_reader(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $space = $this->space();
        $page = $this->page($space, 'Page', 'body');
        $trashed = $this->page($space, 'Trashed');
        $this->tree()->trash($trashed);

        $probed = [];
        foreach ([WikiPageScreen::class, WikiSpaceScreen::class] as $class) {
            $screen = new $class;
            foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                $name = $method->getName();
                if ($method->isStatic() || $method->getDeclaringClass()->getName() !== $class
                    || in_array($name, self::READER, true) || ! $screen->isCallableMethod($name)) {
                    continue;
                }
                $probed[] = $name;
                $this->postJson('/api/admin/'.$class::slug().'/runMethod', ['method' => $name, 'payload' => [
                    'page_id' => $page->id, 'space_id' => $space->id, 'body' => 'hacked', 'edit_title' => 'Hacked',
                    'child_title' => 'x', 'page_title' => 'x', 'move_target' => 'space:DOCS', 'copy_target' => 'space:DOCS',
                    'restore_number' => 1, 'labels' => ['x'], 'trashed_page' => $trashed->id,
                ]])->assertForbidden();
            }
        }

        $this->assertContains('publish', $probed);
        $this->assertContains('saveDraft', $probed);
        $this->assertContains('createPage', $probed);
        $this->assertSame(1, PageVersion::query()->where('page_id', $page->id)->count());
        $this->assertSame(1, Page::query()->count());
    }

    public function test_wiki_access_applies_on_top_of_the_panel_permission(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT, Permissions::SPACES.'.*']);
        $global = $this->tree()->createSpace('ALL', 'Everyone', SpaceType::Global);
        $page = $this->page($global, 'Rules', 'read only');
        $other = $this->tree()->createSpace('BOB', 'Bob', SpaceType::Personal);
        $this->page($other, 'Secret');

        // Readable, but not editable.
        $this->getJson('/api/admin/wiki-page/state?space=ALL&slug=rules')->assertOk()->assertJsonPath('payload.state.found', true);
        $this->postJson('/api/admin/wiki-page/runMethod', ['method' => 'publish', 'payload' => ['page_id' => $page->id, 'body' => 'x', 'edit_title' => 'x']])
            ->assertForbidden();
        // Someone else's personal space does not exist for this user.
        $this->getJson('/api/admin/wiki-page/state?space=BOB&slug=secret')->assertOk()->assertJsonPath('payload.state.found', false);
        $this->getJson('/api/admin/wiki-space/state?space=BOB')->assertOk()->assertJsonPath('payload.state.found', false);
        $this->assertSame(['ALL'], array_column($this->postResourceSearch('wiki-spaces')->assertOk()->json('payload.data'), 'key'));
        // Changing a space needs canAdminister(): this user owns none.
        $this->postResourceUpdate('wiki-spaces', $global->id, ['name' => 'Renamed', 'type' => 'global'])->assertForbidden();
        $this->assertSame('Everyone', $global->fresh()?->name);
    }
}
