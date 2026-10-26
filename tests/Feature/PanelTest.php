<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Models\Favourite;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageDraft;
use Dskripchenko\LaravelAdminWiki\Models\PageView;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\Engagement;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Testing\TestResponse;

final class PanelTest extends TestCase
{
    private const EDITOR = [Permissions::VIEW, Permissions::EDIT, Permissions::SPACES.'.*'];

    public function test_the_space_list_and_creation(): void
    {
        $user = $this->actingAsAdmin(permissions: self::EDITOR);
        $this->space('DOCS');

        $rows = $this->postResourceSearch('wiki-spaces')->assertOk()->json('payload.data');
        $this->assertSame(['DOCS'], array_column($rows, 'key'));

        $this->postResourceCreate('wiki-spaces', ['key' => 'ops', 'name' => 'Operations', 'type' => 'project'])->assertSuccessful();
        $space = Space::findByKey('OPS');
        $this->assertNotNull($space);
        $this->assertSame(SpaceType::Project, $space->type);
        $this->assertSame((string) $user->getAuthIdentifier(), $space->owner_id);

        $this->postResourceCreate('wiki-spaces', ['key' => 'OPS', 'name' => 'Again', 'type' => 'team'])->assertStatus(422);
        $this->postResourceCreate('wiki-spaces', ['key' => '9x', 'name' => 'Bad', 'type' => 'team'])->assertStatus(422);
    }

    public function test_the_space_screen_shows_the_tree_and_creates_pages(): void
    {
        $this->actingAsAdmin(permissions: self::EDITOR);
        $space = $this->space();
        $home = $this->page($space, 'Home');
        $this->page($space, 'Child', parent: $home);

        $response = $this->getJson('/api/admin/wiki-space/state?space=docs')->assertOk();

        $this->assertTrue($response->json('payload.state.found'));
        $this->assertSame($space->id, $response->json('payload.state.space_id'));
        $tree = json_encode($response->json('payload.layout'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('[Home](/admin/screens/wiki-page?space=DOCS&slug=home)', (string) $tree);
        $this->assertStringContainsString('  - [Child]', (string) $tree);

        $this->screen('wiki-space', 'createPage', ['space_id' => $space->id, 'page_title' => 'API', 'page_kind' => 'openapi', 'page_parent' => $home->id])
            ->assertOk()->assertJsonPath('payload.redirect_url', '/admin/screens/wiki-page?space=DOCS&slug=api');
        $api = Page::query()->where('slug', 'api')->firstOrFail();
        $this->assertSame($home->id, $api->parent_id);
        $this->assertStringStartsWith('openapi: 3.0.3', $api->body());

        $this->getJson('/api/admin/wiki-space/state?space=NOPE')->assertOk()->assertJsonPath('payload.state.found', false);
    }

    public function test_the_page_screen_renders_the_page_with_history(): void
    {
        $user = $this->actingAsAdmin(permissions: self::EDITOR);
        $space = $this->space();
        $home = $this->page($space, 'Home', "Intro\n\n{{children}}");
        $this->page($space, 'Guide', parent: $home);
        $this->editor()->publish($home, "Intro v2\n\n{{children}}", null, null, $user, 'second');

        $response = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=home')->assertOk();

        $state = $response->json('payload.state');
        $this->assertSame($home->id, $state['page_id']);
        $this->assertSame(2, $state['version']);
        $this->assertSame([2, 1], array_column($state['versions'], 'number'));
        $this->assertSame('second', $state['versions'][0]['message']);
        $this->assertSame($user->getAttribute('name'), $state['author']);
        $this->assertSame(['Guide'], array_column($state['children'], 'title'));
        $this->assertSame("Intro v2\n\n{{children}}", $state['body'], 'the editor gets the source');
        $layout = (string) json_encode($response->json('payload.layout'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('- [Guide](/admin/screens/wiki-page?space=DOCS&slug=guide)', $layout, 'macros are expanded');
        $this->assertStringContainsString('wiki-diff?space=DOCS&slug=home&from=1&to=2', $layout);
        $this->assertStringContainsString('"id":"wiki-edit"', $layout);
        $this->assertSame(1, PageView::query()->count(), 'the view is recorded');

        // Without a slug the space's home page opens.
        $this->getJson('/api/admin/wiki-page/state?space=DOCS')->assertOk()->assertJsonPath('payload.state.page_id', $home->id);
    }

    public function test_publishing_from_the_edit_modal(): void
    {
        $this->actingAsAdmin(permissions: self::EDITOR);
        $page = $this->page($this->space(), 'Home', "one\ntwo\nthree");
        $base = $page->current_version_id;

        $this->screen('wiki-page', 'saveDraft', ['page_id' => $page->id, 'body' => 'draft text', 'edit_title' => 'Home', 'base_version_id' => $base])->assertOk();
        $this->assertSame('draft text', $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=home')->json('payload.state.body'));

        $this->screen('wiki-page', 'publish', ['page_id' => $page->id, 'body' => "ONE\ntwo\nthree", 'edit_title' => 'Home', 'message' => 'caps', 'base_version_id' => $base])
            ->assertOk()->assertJsonPath('payload.message', 'Published version 2');
        $this->assertSame(0, PageDraft::query()->count());

        // A second editor, still on version 1, changes another line: merged.
        $this->screen('wiki-page', 'publish', ['page_id' => $page->id, 'body' => "one\ntwo\nTHREE", 'edit_title' => 'Home', 'base_version_id' => $base])
            ->assertOk()->assertJsonPath('payload.extra.merged', true);
        $this->assertSame("ONE\ntwo\nTHREE", $page->fresh()?->body());
    }

    public function test_a_conflicting_publish_returns_both_sides_and_keeps_a_draft(): void
    {
        $this->actingAsAdmin(permissions: self::EDITOR);
        $page = $this->page($this->space(), 'Home', "one\ntwo");
        $base = $page->current_version_id;
        $this->editor()->publish($page, "one\nTWO (theirs)");

        $response = $this->screen('wiki-page', 'publish', ['page_id' => $page->id, 'body' => "one\nTwo (mine)", 'edit_title' => 'Home', 'base_version_id' => $base])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('payload.errorKey', 'edit_conflict');

        $this->assertSame("one\nTWO (theirs)", $response->json('payload.conflict.theirs'));
        $this->assertSame("one\nTwo (mine)", $response->json('payload.conflict.ours'));
        $this->assertSame("one\ntwo", $response->json('payload.conflict.base'));
        $draft = PageDraft::query()->firstOrFail();
        $this->assertStringContainsString('<<<<<<<', $draft->body);
        $this->assertSame($page->fresh()?->current_version_id, $draft->base_version_id, 'the draft is rebased on the current version');
    }

    public function test_versions_tree_and_label_actions(): void
    {
        $this->actingAsAdmin(permissions: self::EDITOR);
        $space = $this->space();
        $ops = $this->space('OPS');
        $a = $this->page($space, 'A', 'v1');
        $b = $this->page($space, 'B');
        $this->editor()->publish($a, 'v2');

        $this->screen('wiki-page', 'restoreVersion', ['page_id' => $a->id, 'restore_number' => 1])->assertOk();
        $this->assertSame('v1', $a->fresh()?->body());
        $this->assertSame(3, $a->fresh()?->currentVersion?->number);

        $this->screen('wiki-page', 'compare', ['page_id' => $a->id, 'compare_from' => 1, 'compare_to' => 2])
            ->assertOk()->assertJsonPath('payload.redirect_url', '/admin/screens/wiki-diff?space=DOCS&slug=a&from=1&to=2');

        $this->screen('wiki-page', 'move', ['page_id' => $a->id, 'move_target' => 'page:'.$b->id])->assertOk();
        $this->assertSame($b->id, $a->fresh()?->parent_id);
        $this->screen('wiki-page', 'move', ['page_id' => $b->id, 'move_target' => 'page:'.$a->id])->assertStatus(422)
            ->assertJsonPath('payload.message', 'A page cannot be moved into itself');

        $this->screen('wiki-page', 'copy', ['page_id' => $b->id, 'copy_target' => 'space:OPS', 'copy_title' => 'B copy', 'copy_children' => true])
            ->assertOk()->assertJsonPath('payload.redirect_url', '/admin/screens/wiki-page?space=OPS&slug=b');
        $this->assertSame(2, Page::query()->where('space_id', $ops->id)->count());

        $this->screen('wiki-page', 'setLabels', ['page_id' => $b->id, 'labels' => ['Guide', 'API']])->assertOk();
        $this->assertSame(['api', 'guide'], $this->app->make(Engagement::class)->labels($b));

        $this->screen('wiki-page', 'toggleFavourite', ['page_id' => $b->id])->assertOk();
        $this->assertSame(1, Favourite::query()->count());

        $this->screen('wiki-page', 'trash', ['page_id' => $b->id])->assertOk()
            ->assertJsonPath('payload.redirect_url', '/admin/screens/wiki-space?space=DOCS');
        $this->assertSame(0, Page::query()->where('space_id', $space->id)->count());
        $trash = $this->getJson('/api/admin/wiki-space/state?space=DOCS')->json('payload.state.trash');
        $this->assertSame(['B'], array_column($trash, 'title'), 'only the batch root is listed');

        $this->screen('wiki-space', 'restorePage', ['space_id' => $space->id, 'trashed_page' => $b->id])->assertOk();
        $this->assertSame(2, Page::query()->where('space_id', $space->id)->count());
    }

    public function test_the_diff_screen(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $page = $this->page($this->space(), 'A', "alpha\nbeta");
        $this->editor()->publish($page, "alpha\nBETA\ngamma");

        $state = $this->getJson('/api/admin/wiki-diff/state?space=DOCS&slug=a&from=1&to=2')->assertOk()->json('payload.state');

        $this->assertTrue($state['found']);
        $this->assertSame(2, $state['added']);
        $this->assertSame(1, $state['removed']);
        $this->assertSame('@@ -1,2 +1,3 @@', $state['hunks'][0]['header']);
        $this->assertSame([['type' => 'add', 'text' => 'BETA']], $state['hunks'][0]['lines'][2]['segments']);
        $this->assertStringContainsString("-beta\n+BETA\n+gamma", $state['unified']);

        $this->getJson('/api/admin/wiki-diff/state?space=DOCS&slug=a&from=1&to=9')->assertOk()->assertJsonPath('payload.state.found', false);
    }

    public function test_the_home_screen_lists_spaces_and_personal_pages(): void
    {
        $user = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $space = $this->space();
        $page = $this->page($space, 'A');
        $this->app->make(Engagement::class)->favourite($page, $user);

        $state = $this->getJson('/api/admin/wiki/state')->assertOk()->json('payload.state');

        $this->assertSame(['DOCS'], array_column($state['spaces'], 'key'));
        $this->assertSame(['A'], array_column($state['favourites'], 'title'));
    }

    public function test_the_screens_need_the_view_permission(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::SPACES.'.view']);
        $this->page($this->space(), 'A');

        $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=a')->assertForbidden();
        $this->getJson('/api/admin/wiki/state')->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function screen(string $slug, string $method, array $payload): TestResponse
    {
        return $this->postJson('/api/admin/'.$slug.'/runMethod', ['method' => $method, 'payload' => $payload]);
    }
}
