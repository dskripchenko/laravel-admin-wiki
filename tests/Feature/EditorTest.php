<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Events\PageVersionPublished;
use Dskripchenko\LaravelAdminWiki\Exceptions\EditConflict;
use Dskripchenko\LaravelAdminWiki\Exceptions\InvalidContent;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

final class EditorTest extends TestCase
{
    private const BODY = "# Guide\n\nStep one.\nStep two.\nStep three.\n";

    public function test_every_publish_appends_an_immutable_version(): void
    {
        $page = $this->page($this->space(), 'Guide', self::BODY);
        $user = $this->user('7');

        $result = $this->editor()->publish($page, self::BODY.'Step four.', 'Guide v2', $page->current_version_id, $user, 'add step');

        $this->assertTrue($result->created);
        $version = $result->version;
        $this->assertSame(2, $version->number);
        $this->assertSame('Guide v2', $page->fresh()?->title);
        $this->assertSame($version->id, $page->fresh()?->current_version_id);
        $this->assertSame('7', $version->author_id);
        $this->assertSame('add step', $version->message);
        $this->assertSame(hash('sha256', self::BODY.'Step four.'), $version->hash);

        $this->expectException(\LogicException::class);
        $version->update(['body' => 'tampered']);
    }

    public function test_an_unchanged_publish_writes_nothing(): void
    {
        $page = $this->page($this->space(), 'Guide', self::BODY);

        $result = $this->editor()->publish($page, self::BODY, null, $page->current_version_id);

        $this->assertFalse($result->created);
        $this->assertSame(1, PageVersion::query()->count());
    }

    public function test_restore_is_a_new_version_with_the_old_body(): void
    {
        $page = $this->page($this->space(), 'Guide', self::BODY);
        $this->editor()->publish($page, 'rewritten', 'New title');

        $restored = $this->editor()->restoreVersion($page, 1);

        $this->assertSame(3, $restored->number);
        $this->assertSame(self::BODY, $restored->body);
        $this->assertSame('Guide', $restored->title);
        $this->assertSame('Восстановлена версия 1', $restored->message);
        $this->assertSame(3, PageVersion::query()->where('page_id', $page->id)->count());
    }

    public function test_a_stale_edit_is_merged_with_the_newer_version(): void
    {
        Event::fake([PageVersionPublished::class]);
        $page = $this->page($this->space(), 'Guide', self::BODY);
        $base = (int) $page->current_version_id;
        // Somebody else publishes first.
        $this->editor()->publish($page, str_replace('Step three.', 'Step three, revised.', self::BODY), 'Guide (theirs)', $base);

        $result = $this->editor()->publish($page, str_replace('Step one.', 'Step one, mine.', self::BODY), 'Guide', $base);

        $this->assertTrue($result->merged);
        $this->assertSame(3, $result->version->number);
        $this->assertSame("# Guide\n\nStep one, mine.\nStep two.\nStep three, revised.\n", $result->version->body);
        $this->assertSame('Guide (theirs)', $result->version->title, 'an untouched title keeps the other edit');
    }

    public function test_a_stale_overlapping_edit_is_a_conflict_with_both_sides(): void
    {
        $page = $this->page($this->space(), 'Guide', self::BODY);
        $base = (int) $page->current_version_id;
        $this->editor()->publish($page, str_replace('Step two.', 'Step 2 (theirs).', self::BODY), null, $base);

        try {
            $this->editor()->publish($page, str_replace('Step two.', 'Step 2 (mine).', self::BODY), null, $base);
            $this->fail('conflict expected');
        } catch (EditConflict $conflict) {
            $data = $conflict->toArray();
            $this->assertSame(1, $data['base_version']);
            $this->assertSame(2, $data['current_version']);
            $this->assertSame([['base' => 'Step two.', 'ours' => 'Step 2 (mine).', 'theirs' => 'Step 2 (theirs).']], $conflict->merge->conflicts);
            $this->assertStringContainsString("<<<<<<< ваша правка\nStep 2 (mine).\n=======\nStep 2 (theirs).\n>>>>>>> версия 2", $conflict->merge->text);
        }
        $this->assertSame(2, PageVersion::query()->where('page_id', $page->id)->max('number'));
    }

    public function test_drafts_are_per_user_and_cleared_by_publishing(): void
    {
        $page = $this->page($this->space(), 'Guide', self::BODY);
        $ann = $this->user('1');
        $bob = $this->user('2');

        $this->editor()->saveDraft($page, $ann, 'ann v1');
        $draft = $this->editor()->saveDraft($page, $ann, 'ann v2', 'Ann title');
        $this->editor()->saveDraft($page, $bob, 'bob');

        $this->assertSame('ann v2', $this->editor()->draft($page, $ann)?->body);
        $this->assertSame('Ann title', $draft->title);
        $this->assertSame($page->current_version_id, $draft->base_version_id);
        $this->assertSame(2, DB::table('wiki_page_drafts')->count());

        $this->editor()->publish($page, 'ann v2', null, $draft->base_version_id, $ann);
        $this->assertNull($this->editor()->draft($page, $ann));
        $this->assertTrue($this->editor()->discardDraft($page, $bob));
        $this->assertFalse($this->editor()->discardDraft($page, $bob));
    }

    public function test_openapi_pages_are_validated_on_save(): void
    {
        $space = $this->space();
        $spec = $this->page($space, 'API', '{"openapi": "3.1.0"}', kind: PageKind::OpenApi);

        $this->expectException(InvalidContent::class);
        $this->editor()->publish($spec, 'title: not a spec');
    }

    public function test_the_diff_of_two_versions(): void
    {
        $page = $this->page($this->space(), 'Guide', self::BODY);
        $v2 = $this->editor()->publish($page, str_replace('two', '2', self::BODY))->version;

        $diff = $this->editor()->diff($this->editor()->version($page, 1), $v2);

        $this->assertSame(1, $diff->added);
        $this->assertSame(1, $diff->removed);
        $this->assertStringContainsString("-Step two.\n+Step 2.", $diff->unified());
    }

    public function test_publish_events_fire_only_after_the_transaction_commits(): void
    {
        $page = $this->page($this->space(), 'Guide', self::BODY);
        $seen = [];
        Event::listen(PageVersionPublished::class, function (PageVersionPublished $e) use (&$seen): void {
            $seen[] = $e->version->number;
        });

        DB::beginTransaction();
        $this->editor()->publish($page, 'inside a rolled back transaction');
        DB::rollBack();
        $this->assertSame([], $seen);

        DB::transaction(fn () => $this->editor()->publish($page, 'committed'));
        $this->assertSame([2], $seen);
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }
}
