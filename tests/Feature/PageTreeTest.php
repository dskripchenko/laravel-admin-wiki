<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Events\PageDeleted;
use Dskripchenko\LaravelAdminWiki\Events\PageMoved;
use Dskripchenko\LaravelAdminWiki\Events\PageRestored;
use Dskripchenko\LaravelAdminWiki\Events\PageVersionPublished;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageLabel;
use Dskripchenko\LaravelAdminWiki\Services\TreeNode;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Support\Facades\Event;

final class PageTreeTest extends TestCase
{
    public function test_a_space_gets_its_first_root_page_as_home_and_unique_slugs(): void
    {
        $space = $this->space('docs');
        $home = $this->page($space, 'Добро пожаловать');
        $again = $this->page($space, 'Добро пожаловать');
        $child = $this->page($space, 'Child', parent: $home);

        $this->assertSame('DOCS', $space->key);
        $this->assertSame($home->id, $space->fresh()?->home_page_id);
        $this->assertSame('dobro-pozalovat', $home->slug);
        $this->assertSame('dobro-pozalovat-2', $again->slug);
        $this->assertSame([0, 1], [$home->position, $again->position]);
        $this->assertSame(0, $child->position);
        $this->assertSame(1, $home->currentVersion?->number);
    }

    public function test_space_keys_are_validated_and_unique(): void
    {
        $this->space('DOCS');
        foreach (['DOCS', '1AB', 'A-B', ''] as $key) {
            try {
                $this->tree()->createSpace($key, 'X');
                $this->fail($key);
            } catch (WikiException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_move_reorders_siblings_and_refuses_cycles(): void
    {
        Event::fake([PageMoved::class]);
        $space = $this->space();
        $a = $this->page($space, 'A');
        $b = $this->page($space, 'B');
        $c = $this->page($space, 'C');
        $a1 = $this->page($space, 'A1', parent: $a);
        $a11 = $this->page($space, 'A11', parent: $a1);

        $this->tree()->move($c, null, position: 0);
        $this->assertSame(['C', 'A', 'B'], $this->titles(Page::query()->whereNull('parent_id')->orderBy('position')->get()->all()));

        $this->tree()->move($b, $a1, position: 0);
        $this->assertSame(['B', 'A11'], $this->titles($a1->children()->get()->all()));
        $this->assertSame(['C', 'A'], $this->titles(Page::query()->whereNull('parent_id')->orderBy('position')->get()->all()));
        Event::assertDispatched(PageMoved::class, fn (PageMoved $e) => $e->page->is($b) && $e->fromParentId === null && $e->pageIds === [$b->id]);

        foreach ([$a, $a1, $a11] as $target) {
            try {
                $this->tree()->move($a, $target);
                $this->fail('cycle');
            } catch (WikiException $e) {
                $this->assertSame('Нельзя переместить страницу внутрь неё самой', $e->getMessage());
            }
        }
    }

    public function test_moving_to_another_space_carries_the_subtree_and_renames_collisions(): void
    {
        $docs = $this->space('DOCS');
        $ops = $this->space('OPS');
        $guide = $this->page($docs, 'Guide');
        $setup = $this->page($docs, 'Setup', parent: $guide);
        $this->page($ops, 'Setup');

        $this->tree()->move($guide, null, $ops);

        $this->assertSame($ops->id, $guide->fresh()?->space_id);
        $setup = $setup->fresh();
        $this->assertSame($ops->id, $setup?->space_id);
        $this->assertSame('setup-2', $setup?->slug);
        $this->assertNull($docs->fresh()?->home_page_id, 'the home page left the space');
    }

    public function test_a_parent_in_another_space_or_in_the_trash_is_refused(): void
    {
        $docs = $this->space('DOCS');
        $ops = $this->space('OPS');
        $page = $this->page($docs, 'Page');
        $foreign = $this->page($ops, 'Foreign');

        $this->expectException(WikiException::class);
        $this->tree()->move($page, $foreign, $docs);
    }

    public function test_copy_duplicates_the_subtree_with_labels_and_fresh_versions(): void
    {
        Event::fake([PageVersionPublished::class]);
        $space = $this->space();
        $root = $this->page($space, 'Root', 'root body');
        $this->editor()->publish($root, 'root body v2');
        $child = $this->page($space, 'Child', 'child body', $root);
        PageLabel::query()->create(['page_id' => $root->id, 'label' => 'api']);

        $copy = $this->tree()->copy($root, null, title: 'Root copy');

        $this->assertSame('Root copy', $copy->title);
        $this->assertSame('root-2', $copy->slug);
        $this->assertSame('root body v2', $copy->fresh()?->body());
        $this->assertSame(1, $copy->fresh()?->currentVersion?->number);
        $this->assertSame('Копия DOCS/root, версия 2', $copy->fresh()?->currentVersion?->message);
        $this->assertSame(['api'], PageLabel::query()->where('page_id', $copy->id)->pluck('label')->all());
        $children = $copy->children()->get();
        $this->assertCount(1, $children);
        $this->assertSame('child body', $children[0]->body());
        $this->assertNotSame($child->id, $children[0]->id);
        Event::assertDispatchedTimes(PageVersionPublished::class, 5);

        $this->expectException(WikiException::class);
        $this->tree()->copy($root, $child);
    }

    public function test_trash_and_restore_work_on_the_whole_subtree(): void
    {
        Event::fake([PageDeleted::class, PageRestored::class]);
        $space = $this->space();
        $home = $this->page($space, 'Home');
        $a = $this->page($space, 'A');
        $a1 = $this->page($space, 'A1', parent: $a);
        $a2 = $this->page($space, 'A2', parent: $a);
        $this->tree()->trash($a2);

        $ids = $this->tree()->trash($a);

        $this->assertSame([$a->id, $a1->id], $ids, 'A2 stays in its own batch');
        $this->assertSame(['Home'], $this->titles(Page::query()->get()->all()));
        Event::assertDispatched(PageDeleted::class, fn (PageDeleted $e) => $e->pageIds === [$a->id, $a1->id]);

        // Restoring a page restores its batch, not the earlier one.
        $restored = $this->tree()->restore(Page::onlyTrashed()->findOrFail($a1->id));
        $this->assertEqualsCanonicalizing([$a->id, $a1->id], $restored);
        $this->assertSame(['Home', 'A', 'A1'], $this->titles(Page::query()->orderBy('id')->get()->all()));
        $this->assertTrue(Page::withTrashed()->findOrFail($a2->id)->trashed());
        Event::assertDispatched(PageRestored::class, fn (PageRestored $e) => $e->page->is($a));

        // A batch whose parent is gone comes back at the root.
        $this->tree()->trash(Page::query()->findOrFail($a->id));
        $this->tree()->restore(Page::onlyTrashed()->findOrFail($a2->id));
        $this->assertNull(Page::query()->findOrFail($a2->id)->parent_id);
        $this->assertSame($home->id, $space->fresh()?->home_page_id);
    }

    public function test_trashing_the_home_page_clears_it(): void
    {
        $space = $this->space();
        $home = $this->page($space, 'Home');

        $this->tree()->trash($home);

        $this->assertNull($space->fresh()?->home_page_id);
        $this->expectException(WikiException::class);
        $this->tree()->trash($home);
    }

    public function test_the_tree_is_nested_in_order_and_archive_is_a_flag(): void
    {
        $space = $this->space();
        $a = $this->page($space, 'A');
        $b = $this->page($space, 'B');
        $this->page($space, 'B1', parent: $b);
        $this->tree()->archive($a);

        $nodes = iterator_to_array(TreeNode::flatten($this->tree()->tree($space)), false);

        $this->assertSame(['A', 'B', 'B1'], array_map(fn (TreeNode $n) => $n->page->title, $nodes));
        $this->assertSame([0, 0, 1], array_map(fn (TreeNode $n) => $n->depth, $nodes));
        $this->assertTrue($nodes[0]->page->isArchived());
        $this->assertSame(['B'], $this->titles($this->tree()->ancestors($nodes[2]->page)));
    }

    /**
     * @param  list<Page>  $pages
     * @return list<string>
     */
    private function titles(array $pages): array
    {
        return array_map(fn (Page $p) => $p->title, $pages);
    }
}
