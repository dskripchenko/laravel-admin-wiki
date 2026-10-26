<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Models\PageComment;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\CommentThreads;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Testing\TestResponse;

final class CommentPanelTest extends TestCase
{
    public function test_a_reader_comments_on_a_quote_and_the_thread_is_listed_with_it(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $page = $this->page($this->space(), 'Deploy', "Run the migrations first.\n\nThen restart.");

        $this->screen('addComment', ['page_id' => $page->id, 'comment_quote' => 'the migrations', 'comment_body' => 'Which ones?'])->assertOk();
        $thread = PageComment::query()->firstOrFail();
        $this->screen('replyComment', ['page_id' => $page->id, 'thread_id' => $thread->id, 'reply_body' => 'All of them.'])->assertOk();
        $this->screen('addComment', ['page_id' => $page->id, 'comment_quote' => 'not in the text', 'comment_body' => 'x'])
            ->assertStatus(422)->assertJsonPath('payload.message', 'The quote is not in the current version of the page');

        $response = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=deploy')->assertOk();
        $anchored = $response->json('payload.state.comments.anchored');
        $this->assertSame([$thread->id], array_column($anchored, 'id'));
        $this->assertSame('the migrations', $anchored[0]['quote']);
        $this->assertSame([4, 18], [$anchored[0]['start'], $anchored[0]['end']]);
        $this->assertSame(['All of them.'], array_column($anchored[0]['replies'], 'body'));
        $layout = (string) json_encode($response->json('payload.layout'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('Comments (1)', $layout);
        $this->assertStringContainsString('> the migrations', $layout);

        // The author may resolve their own thread.
        $this->screen('resolveComment', ['page_id' => $page->id, 'thread_id' => $thread->id])->assertOk();
        $this->assertTrue($thread->fresh()?->isResolved());
        $this->screen('reopenComment', ['page_id' => $page->id, 'thread_id' => $thread->id, 'reopen_reason' => 'Still unclear'])->assertOk();
        $this->assertFalse($thread->fresh()?->isResolved());
        $this->assertSame(2, $thread->replies()->count());
    }

    public function test_another_reader_may_not_resolve_a_thread(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $page = $this->page($this->space(), 'Deploy', 'Run the migrations first.');
        $thread = $this->app->make(CommentThreads::class)->start($page, $this->someone('999'), 'Which ones?', 'the migrations');

        $this->screen('resolveComment', ['page_id' => $page->id, 'thread_id' => $thread->id])->assertForbidden();
        $this->assertFalse($thread->fresh()?->isResolved());
    }

    public function test_an_editor_resolves_and_orphans_are_listed_apart(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $page = $this->page($this->space(), 'Deploy', 'Run the migrations first.');
        $thread = $this->app->make(CommentThreads::class)->start($page, $this->someone('999'), 'Which ones?', 'the migrations');

        $this->editor()->publish($page, 'Schema changes are applied automatically.');
        $response = $this->getJson('/api/admin/wiki-page/state?space=DOCS&slug=deploy')->assertOk();
        $this->assertSame([], $response->json('payload.state.comments.anchored'));
        $this->assertSame([$thread->id], array_column($response->json('payload.state.comments.orphaned'), 'id'));
        $this->assertStringContainsString('**Orphaned**', (string) json_encode($response->json('payload.layout'), JSON_UNESCAPED_UNICODE));

        $this->screen('resolveComment', ['page_id' => $page->id, 'thread_id' => $thread->id])->assertOk();
        $this->assertTrue($thread->fresh()?->isResolved());
    }

    private function someone(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function screen(string $method, array $payload): TestResponse
    {
        return $this->postJson('/api/admin/wiki-page/runMethod', ['method' => $method, 'payload' => $payload]);
    }
}
