<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Access\PageAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\GroupResolver;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Events\PageRestrictionsChanged;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Rendering\PageRenderer;
use Dskripchenko\LaravelAdminWiki\Services\Engagement;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Dskripchenko\LaravelAdminWiki\Services\TreeNode;
use Dskripchenko\LaravelAdminWiki\Tests\Fixtures\RestrictedAccess;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Event;

final class RestrictionsTest extends TestCase
{
    protected function defineAdditionalEnvironment($app): void
    {
        $app['config']->set('admin-wiki.access', RestrictedAccess::class);
        $app->scoped(GroupResolver::class, static fn () => new class implements GroupResolver
        {
            public function groupsOf(Authenticatable $user): array
            {
                return (string) $user->getAuthIdentifier() === '3' ? ['security'] : [];
            }
        });
    }

    public function test_a_view_restriction_hides_the_page_and_its_descendants(): void
    {
        $space = $this->space();
        $open = $this->page($space, 'Open');
        $secret = $this->page($space, 'Secret', parent: $open);
        $child = $this->page($space, 'Secret child', parent: $secret);
        $grandchild = $this->page($space, 'Secret grandchild', parent: $child);

        $this->restrictions()->set($secret, RestrictionType::View, ['user:1', 'group:security']);

        $this->assertSame(['Open'], $this->visibleTitles($this->user('2')));
        $this->assertSame(['Open'], $this->visibleTitles(null));
        $this->assertSame(['Open', 'Secret', 'Secret child', 'Secret grandchild'], $this->visibleTitles($this->user('1')));
        $this->assertSame(['Open', 'Secret', 'Secret child', 'Secret grandchild'], $this->visibleTitles($this->user('3')), 'through a group');
        $this->assertFalse($this->access()->canView($this->user('2'), $grandchild));
        $this->assertTrue($this->access()->canView($this->user('3'), $grandchild));
        $this->assertSame(1, Page::query()->visibleTo($this->user('2'))->paginate(10)->total(), 'paginates in SQL');
    }

    public function test_nested_view_restrictions_must_all_be_passed(): void
    {
        $space = $this->space();
        $outer = $this->page($space, 'Outer');
        $inner = $this->page($space, 'Inner', parent: $outer);
        $this->restrictions()->set($outer, RestrictionType::View, ['1', '2']);
        $this->restrictions()->set($inner, RestrictionType::View, ['2', 'group:security']);

        $this->assertSame(['Outer'], $this->visibleTitles($this->user('1')));
        $this->assertSame(['Inner', 'Outer'], $this->visibleTitles($this->user('2')));
        $this->assertSame([], $this->visibleTitles($this->user('3')), 'named below but not above');
        $this->assertSame(
            [['page_id' => $inner->id, 'subjects' => ['user:2', 'group:security']], ['page_id' => $outer->id, 'subjects' => ['user:1', 'user:2']]],
            $this->restrictions()->viewRestrictions($inner),
        );
    }

    public function test_an_edit_restriction_applies_to_the_page_only(): void
    {
        $space = $this->space();
        $page = $this->page($space, 'Runbook');
        $child = $this->page($space, 'Step', parent: $page);
        $this->restrictions()->set($page, RestrictionType::Edit, ['user:1']);

        $this->assertTrue($this->access()->canView($this->user('2'), $page));
        $this->assertFalse($this->access()->canEdit($this->user('2'), $page));
        $this->assertTrue($this->access()->canEdit($this->user('1'), $page));
        $this->assertTrue($this->access()->canEdit($this->user('2'), $child), 'not inherited');
        $this->assertTrue($this->access()->canEdit($this->user('2'), $space), 'the space itself is untouched');
    }

    public function test_restrictions_only_narrow_what_wiki_access_allows(): void
    {
        $owner = $this->user('5');
        $personal = $this->tree()->createSpace('ANN', 'Ann', SpaceType::Personal, owner: $owner);
        $diary = $this->page($personal, 'Diary');
        $this->restrictions()->set($diary, RestrictionType::View, ['user:2']);

        $this->assertFalse($this->access()->canView($this->user('2'), $diary), 'named, but the space is not visible to them');
        $this->assertFalse($this->access()->canEdit($this->user('2'), $diary));
    }

    public function test_the_acting_user_is_kept_in_the_list_and_administrators_see_what_is_restricted(): void
    {
        $owner = $this->user('5');
        $space = $this->tree()->createSpace('TEAM', 'Team', SpaceType::Team, owner: $owner);
        $page = $this->page($space, 'Plan');

        $stored = $this->restrictions()->set($page, RestrictionType::View, ['group:security', 'bogus:x', ' '], $this->user('1'));
        $this->assertSame(['user:1', 'group:security'], $stored);
        $this->assertSame(['user:1'], $this->restrictions()->set($page, RestrictionType::Edit, ['user:1'], $this->user('1')), 'already named: not added twice');

        $this->assertFalse($this->access()->canView($owner, $page), 'restrictions bind space administrators too');
        $this->assertFalse($this->access()->canView($this->user('2'), $page));
        $this->assertSame(
            [['page_id' => $page->id, 'title' => 'Plan', 'view' => ['user:1', 'group:security'], 'edit' => ['user:1']]],
            $this->restrictions()->restricted($space),
        );

        $this->assertSame([], $this->restrictions()->set($page, RestrictionType::View, [], $owner));
        $this->assertTrue($this->access()->canView($this->user('2'), $page), 'lifted');
    }

    public function test_moving_a_page_under_a_restricted_one_hides_it(): void
    {
        $space = $this->space();
        $secret = $this->page($space, 'Secret');
        $plain = $this->page($space, 'Plain');
        $this->restrictions()->set($secret, RestrictionType::View, ['user:1']);
        $this->assertTrue($this->access()->canView($this->user('2'), $plain));

        $this->tree()->move($plain, $secret);

        $this->assertFalse($this->access()->canView($this->user('2'), $plain));
    }

    public function test_a_change_reports_the_pages_whose_visibility_changed(): void
    {
        Event::fake([PageRestrictionsChanged::class]);
        $space = $this->space();
        $page = $this->page($space, 'A');
        $child = $this->page($space, 'B', parent: $page);

        $this->restrictions()->set($page, RestrictionType::View, ['user:1'], $this->user('1'));
        $this->restrictions()->set($page, RestrictionType::Edit, ['user:1'], $this->user('1'));

        Event::assertDispatched(PageRestrictionsChanged::class, static fn (PageRestrictionsChanged $e): bool => $e->type === RestrictionType::View && $e->pageIds === [$page->id, $child->id] && $e->userId === '1');
        Event::assertDispatched(PageRestrictionsChanged::class, static fn (PageRestrictionsChanged $e): bool => $e->type === RestrictionType::Edit && $e->pageIds === [$page->id]);
    }

    public function test_the_tree_macros_and_personal_lists_do_not_leak_restricted_titles(): void
    {
        $space = $this->space();
        $home = $this->page($space, 'Home', "{{children}}\n\n{{include:DOCS/secret-plans}}");
        $secret = $this->page($space, 'Secret plans', 'classified', $home);
        $this->page($space, 'Hidden sub-plan', parent: $secret);
        $this->page($space, 'Public', parent: $home);
        $bob = $this->user('2');
        $this->app->make(Engagement::class)->favourite($secret, $bob);
        $this->app->make(Engagement::class)->recordView($secret, $bob);
        $this->restrictions()->set($secret, RestrictionType::View, ['user:1']);

        $titles = array_map(static fn (TreeNode $n): string => $n->page->title, iterator_to_array(TreeNode::flatten($this->tree()->visibleTree($space, $bob)), false));
        $this->assertSame(['Home', 'Public'], $titles);
        $this->assertCount(4, iterator_to_array(TreeNode::flatten($this->tree()->tree($space)), false), 'the unfiltered tree is for internal use');

        $rendered = $this->app->make(PageRenderer::class)->render($home, $bob);
        $this->assertStringContainsString('[Public]', $rendered);
        $this->assertStringNotContainsString('Secret', $rendered);
        $this->assertStringNotContainsString('classified', $rendered);
        $this->assertStringContainsString('[Secret plans]', $this->app->make(PageRenderer::class)->render($home, $this->user('1')));

        $this->assertSame([], $this->app->make(Engagement::class)->favourites($bob));
        $this->assertSame([], $this->app->make(Engagement::class)->recentlyViewed($bob));
    }

    private function restrictions(): PageRestrictions
    {
        return $this->app->make(PageRestrictions::class);
    }

    private function access(): PageAccess
    {
        return $this->app->make(PageAccess::class);
    }

    /**
     * @return list<string>
     */
    private function visibleTitles(?User $user): array
    {
        return array_values(array_map('strval', Page::query()->visibleTo($user)->orderBy('title')->pluck('title')->all()));
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }
}
