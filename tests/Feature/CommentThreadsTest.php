<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\AnchorStatus;
use Dskripchenko\LaravelAdminWiki\Events\CommentsReanchored;
use Dskripchenko\LaravelAdminWiki\Events\CommentThreadResolved;
use Dskripchenko\LaravelAdminWiki\Events\PageCommentAdded;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\PageComment;
use Dskripchenko\LaravelAdminWiki\Services\CommentThreads;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Event;

final class CommentThreadsTest extends TestCase
{
    private const BODY = "# Deploy\n\nRun the migrations first.\n\nThen restart the workers.\n";

    public function test_a_thread_is_anchored_to_a_quote_of_the_current_version(): void
    {
        Event::fake([PageCommentAdded::class]);
        $page = $this->page($this->space(), 'Deploy', self::BODY);

        $thread = $this->comments()->start($page, $this->user('1'), 'Which migrations?', 'the migrations');

        $this->assertSame(AnchorStatus::Anchored, $thread->anchor_status);
        $this->assertSame($page->current_version_id, $thread->version_id);
        $this->assertSame('the migrations', $thread->quote);
        $this->assertSame([14, 28], [$thread->offset_start, $thread->offset_end]);
        $this->assertSame("ploy\n\nRun ", mb_substr((string) $thread->prefix, -10));
        $this->assertStringStartsWith(' first.', (string) $thread->suffix);
        Event::assertDispatched(PageCommentAdded::class);
    }

    public function test_a_quote_must_be_in_the_page_and_a_comment_must_have_text(): void
    {
        $page = $this->page($this->space(), 'Deploy', self::BODY);

        $this->assertRefused('Цитата не найдена в текущей версии страницы', fn () => $this->comments()->start($page, $this->user('1'), 'x', 'not there'));
        $this->assertRefused('Напишите текст комментария', fn () => $this->comments()->start($page, $this->user('1'), '  ', 'the migrations'));
        $this->assertSame(0, PageComment::query()->count());
    }

    public function test_a_thread_without_a_quote_is_about_the_whole_page(): void
    {
        $page = $this->page($this->space(), 'Deploy', self::BODY);

        $thread = $this->comments()->start($page, $this->user('1'), 'Outdated?');
        $this->editor()->publish($page, 'Completely new text.');

        $thread->refresh();
        $this->assertSame(AnchorStatus::Page, $thread->anchor_status);
        $this->assertSame([$thread->id], $this->ids($this->comments()->threads($page)['page']));
    }

    public function test_a_range_can_be_given_instead_of_a_quote(): void
    {
        $page = $this->page($this->space(), 'Deploy', self::BODY);

        $thread = $this->comments()->startAt($page, $this->user('1'), 'Why?', 37, 44);

        $this->assertSame('Then re', $thread->quote);
        $this->assertRefused('Выделите текст для комментария', fn () => $this->comments()->startAt($page, $this->user('1'), 'x', 5, 5));
    }

    public function test_replies_resolve_and_reopen(): void
    {
        Event::fake([CommentThreadResolved::class]);
        $page = $this->page($this->space(), 'Deploy', self::BODY);
        $thread = $this->comments()->start($page, $this->user('1'), 'Which migrations?', 'the migrations');

        $reply = $this->comments()->reply($thread, $this->user('2'), 'All pending ones.');
        $nested = $this->comments()->reply($reply, $this->user('1'), 'Thanks');

        $this->assertSame($thread->id, $reply->parent_id);
        $this->assertSame($thread->id, $nested->parent_id, 'a reply to a reply joins the thread');
        $this->assertSame(['All pending ones.', 'Thanks'], $thread->replies()->pluck('body')->all());

        $this->comments()->resolve($thread, $this->user('2'));
        $this->assertTrue($thread->fresh()?->isResolved());
        $this->assertSame('2', $thread->fresh()?->resolved_by);
        $this->assertRefused('Обсуждение закрыто: откройте его снова, чтобы ответить', fn () => $this->comments()->reply($thread, $this->user('1'), 'more'));
        $groups = $this->comments()->threads($page);
        $this->assertSame([], $groups['anchored']);
        $this->assertSame([$thread->id], $this->ids($groups['resolved']));

        $this->comments()->reopen($thread->fresh() ?? $thread, $this->user('1'));
        $this->assertFalse($thread->fresh()?->isResolved());
        Event::assertDispatchedTimes(CommentThreadResolved::class, 2);
    }

    public function test_a_new_version_moves_the_anchor_with_its_quote(): void
    {
        Event::fake([CommentsReanchored::class]);
        $page = $this->page($this->space(), 'Deploy', self::BODY);
        $thread = $this->comments()->start($page, $this->user('1'), 'Which?', 'the migrations');

        $version = $this->editor()->publish($page, "# Deploy\n\nBack up the database.\n\nRun the migrations first.\n")->version;

        $thread->refresh();
        $this->assertSame(AnchorStatus::Anchored, $thread->anchor_status);
        $this->assertSame($version->id, $thread->version_id);
        $this->assertSame([37, 51], [$thread->offset_start, $thread->offset_end]);
        $this->assertSame("ase.\n\nRun ", mb_substr((string) $thread->prefix, -10), 'the context is refreshed');
        Event::assertDispatched(CommentsReanchored::class, static fn (CommentsReanchored $e): bool => $e->anchoredIds === [$thread->id] && $e->orphanedIds === []);
    }

    public function test_a_thread_whose_quote_is_gone_is_orphaned_and_can_come_back(): void
    {
        Event::fake([CommentsReanchored::class]);
        $page = $this->page($this->space(), 'Deploy', self::BODY);
        $thread = $this->comments()->start($page, $this->user('1'), 'Which?', 'the migrations');
        $other = $this->comments()->start($page, $this->user('1'), 'How?', 'restart the workers');

        $v2 = $this->editor()->publish($page, "# Deploy\n\nApply the schema changes first.\n\nThen restart the workers.\n")->version;

        $thread->refresh();
        $this->assertSame(AnchorStatus::Orphaned, $thread->anchor_status);
        $this->assertSame($v2->id, $thread->version_id);
        $this->assertSame('the migrations', $thread->quote, 'the last known quote is kept');
        Event::assertDispatched(CommentsReanchored::class, static fn (CommentsReanchored $e): bool => $e->orphanedIds === [$thread->id] && $e->anchoredIds === [$other->id]);
        $groups = $this->comments()->threads($page);
        $this->assertSame([$other->id], $this->ids($groups['anchored']));
        $this->assertSame([$thread->id], $this->ids($groups['orphaned']));

        // Restoring the old text brings the quote, and the thread, back.
        $this->editor()->restoreVersion($page, 1);
        $this->assertSame(AnchorStatus::Anchored, $thread->fresh()?->anchor_status);
        $this->assertSame(14, $thread->fresh()?->offset_start);
    }

    public function test_a_repeated_quote_follows_its_own_context(): void
    {
        $page = $this->page($this->space(), 'Config', "Staging: TIMEOUT=30\nProduction: TIMEOUT=60\n");
        $thread = $this->comments()->start($page, $this->user('1'), 'Too long?', 'TIMEOUT', prefix: 'Production: ');
        $this->assertSame(32, $thread->offset_start);

        $this->editor()->publish($page, "Production: TIMEOUT=60\nStaging: TIMEOUT=30\nDev: TIMEOUT=5\n");

        $this->assertSame(12, $thread->fresh()?->offset_start, 'the production line moved to the top');
    }

    public function test_resolved_threads_are_not_carried_and_reopen_finds_them_again(): void
    {
        $page = $this->page($this->space(), 'Deploy', self::BODY);
        $thread = $this->comments()->start($page, $this->user('1'), 'Which?', 'the migrations');
        $v1 = $thread->version_id;
        $this->comments()->resolve($thread, $this->user('1'));

        $this->editor()->publish($page, "Intro.\n\n".self::BODY);
        $this->assertSame($v1, $thread->fresh()?->version_id, 'resolved threads stay where they were');

        $this->comments()->reopen($thread->fresh() ?? $thread, $this->user('1'));
        $this->assertSame($page->fresh()?->current_version_id, $thread->fresh()?->version_id);
        $this->assertSame(22, $thread->fresh()?->offset_start);
    }

    public function test_threads_catch_up_with_a_version_written_without_the_editor(): void
    {
        $page = $this->page($this->space(), 'Deploy', self::BODY);
        $thread = $this->comments()->start($page, $this->user('1'), 'Which?', 'the migrations');
        $this->editor()->publish($page, "Moved.\n\n".self::BODY);
        // As if the anchor had never been checked against the current version.
        PageComment::query()->whereKey($thread->id)->update(['version_id' => null, 'offset_start' => 14]);

        $groups = $this->comments()->threads($page->fresh() ?? $page);

        $this->assertSame([$thread->id], $this->ids($groups['anchored']));
        $this->assertSame(22, $thread->fresh()?->offset_start);
    }

    private function comments(): CommentThreads
    {
        return $this->app->make(CommentThreads::class);
    }

    /**
     * @param  list<PageComment>  $threads
     * @return list<int>
     */
    private function ids(array $threads): array
    {
        return array_map(static fn (PageComment $c): int => $c->id, $threads);
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }

    private function assertRefused(string $message, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected a refusal: '.$message);
        } catch (WikiException $e) {
            $this->assertSame($message, $e->translated());
        }
    }
}
