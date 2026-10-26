<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Testing\TestResponse;

final class RestrictionPanelTest extends TestCase
{
    public function test_screens_do_not_show_a_page_the_user_may_not_see(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $space = $this->space();
        $home = $this->page($space, 'Home', '{{children}}');
        $secret = $this->page($space, 'Secret plans', 'v1', $home);
        $this->page($space, 'Hidden sub-plan', parent: $secret);
        $this->page($space, 'Public', parent: $home);
        $this->editor()->publish($secret, 'v2');
        $this->app->make(PageRestrictions::class)->set($secret, RestrictionType::View, ['user:99999']);

        $spaceScreen = (string) json_encode($this->getJson('/api/admin/wiki-space/state?space=DOCS')->assertOk()->json('payload'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Public', $spaceScreen);
        $this->assertStringNotContainsString('Secret', $spaceScreen);
        $this->assertStringNotContainsString('Hidden sub-plan', $spaceScreen);
        $this->assertStringNotContainsString('Page restrictions', $spaceScreen, 'not an administrator of the space');

        $homeScreen = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=home')->assertOk()->json('payload');
        $this->assertSame(['Public'], array_column($homeScreen['state']['children'], 'title'));
        $this->assertStringNotContainsString('Secret', (string) json_encode($homeScreen, JSON_UNESCAPED_UNICODE), 'neither children, macros nor move targets');

        $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=secret-plans')->assertOk()->assertJsonPath('payload.state.found', false);
        $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=hidden-sub-plan')->assertOk()->assertJsonPath('payload.state.found', false);
        $this->getJson('/api/admin/wiki-diff/state?space=DOCS&slug=secret-plans&from=1&to=2')->assertOk()->assertJsonPath('payload.state.found', false);
        $this->screen('wiki-page', 'publish', ['page_id' => $secret->id, 'body' => 'x', 'edit_title' => 'x'])->assertStatus(422);
    }

    public function test_an_editor_restricts_a_page_and_stays_on_the_list(): void
    {
        $user = $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $page = $this->page($this->space(), 'Runbook');

        $this->screen('wiki-page', 'setRestrictions', ['page_id' => $page->id, 'view_subjects' => ['group:ops'], 'edit_subjects' => []])
            ->assertOk()->assertJsonPath('payload.message', 'Restrictions saved');

        $response = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=runbook')->assertOk();
        $this->assertSame(['user:'.$user->getAuthIdentifier(), 'group:ops'], $response->json('payload.state.restrictions.view'));
        $this->assertStringContainsString('Viewing is restricted to: '.$user->getAttribute('name').', group:ops', (string) json_encode($response->json('payload.layout'), JSON_UNESCAPED_UNICODE));
    }

    public function test_an_edit_restriction_keeps_the_page_readable_but_not_editable(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $page = $this->page($this->space(), 'Runbook', 'v1');
        $this->app->make(PageRestrictions::class)->set($page, RestrictionType::Edit, ['user:99999']);

        $response = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=runbook')->assertOk();
        $this->assertTrue($response->json('payload.state.found'));
        $this->assertStringNotContainsString('"id":"wiki-edit"', (string) json_encode($response->json('payload.layout')));
        $this->screen('wiki-page', 'publish', ['page_id' => $page->id, 'body' => 'x', 'edit_title' => 'x'])->assertForbidden();
        $this->assertSame('v1', $page->fresh()?->body());
    }

    public function test_a_space_administrator_lists_and_lifts_restrictions(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT, Permissions::MANAGE]);
        $space = $this->space();
        $page = $this->page($space, 'Locked away');
        $this->app->make(PageRestrictions::class)->set($page, RestrictionType::View, ['user:99999']);

        $layout = (string) json_encode($this->getJson('/api/admin/wiki-space/state?space=DOCS')->json('payload.layout'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('| Locked away | user:99999 |  |', $layout);

        $this->screen('wiki-space', 'liftRestrictions', ['space_id' => $space->id, 'restricted_page' => $page->id])->assertOk();
        $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=locked-away')->assertOk()->assertJsonPath('payload.state.found', true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function screen(string $slug, string $method, array $payload): TestResponse
    {
        return $this->postJson('/api/admin/'.$slug.'/runMethod', ['method' => $method, 'payload' => $payload]);
    }
}
