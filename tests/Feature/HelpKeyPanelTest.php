<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageHelp;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Testing\TestResponse;

final class HelpKeyPanelTest extends TestCase
{
    public function test_an_editor_binds_a_page_to_a_screen_and_lets_it_go(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $page = $this->page($this->space(), 'How to keep clients', 'Text');

        $this->screen($page->id, 'r/clients')->assertOk()->assertJsonPath('payload.message', 'Help saved');
        $this->assertSame('r/clients', $page->fresh()?->help_key);
        $state = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=how-to-keep-clients')->assertOk();
        $this->assertSame('r/clients', $state->json('payload.state.help_key'));
        $this->assertTrue($this->offersTheAction($state), 'the editor is offered the action');
        $this->assertTrue(str_contains((string) json_encode($state->json('payload.layout')), '"name":"help_key"'), 'and sees the key on the page');

        $this->screen($page->id, '')->assertOk()->assertJsonPath('payload.message', 'Help cleared');
        $this->assertNull($page->fresh()?->help_key);
    }

    public function test_a_wrong_or_taken_key_is_refused_with_a_reason(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $space = $this->space();
        $first = $this->page($space, 'First', 'Text');
        $second = $this->page($space, 'Second', 'Text');
        app(PageHelp::class)->assign($first, 'r/clients');

        $this->screen($second->id, 'clients')->assertStatus(422);
        $taken = $this->screen($second->id, 'r/clients')->assertStatus(422);
        $this->assertSame('The key r/clients already belongs to another page', $taken->json('payload.message'));
        $this->assertNull($second->fresh()?->help_key);
    }

    public function test_a_reader_cannot_bind_a_page_and_does_not_see_the_action(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $page = $this->page($this->space(), 'How to keep clients', 'Text');
        app(PageHelp::class)->assign($page, 'r/clients');

        $this->screen($page->id, 'r/orders')->assertForbidden();
        $this->assertSame('r/clients', $page->fresh()?->help_key);
        $state = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=how-to-keep-clients')->assertOk();
        $this->assertFalse($this->offersTheAction($state));
        $this->assertFalse(str_contains((string) json_encode($state->json('payload.layout')), '"name":"help_key"'));
    }

    /**
     * The action sits in the command bar, in the "More" menu. A bare boolean:
     * on a failure the whole payload would be printed.
     */
    private function offersTheAction(TestResponse $state): bool
    {
        return str_contains((string) json_encode($state->json('payload.command_bar')), 'setHelpKey');
    }

    private function screen(int $pageId, string $key): TestResponse
    {
        return $this->postJson('/api/admin/wiki-page/runMethod', ['method' => 'setHelpKey', 'payload' => ['page_id' => $pageId, 'help_key' => $key]]);
    }
}
