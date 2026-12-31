<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Access\PermissiveAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageHelp;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Dskripchenko\LaravelAdminWiki\Services\PageTree;
use Dskripchenko\LaravelAdminWiki\Tests\Fixtures\RestrictedAccess;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;

final class PageHelpTest extends TestCase
{
    private function help(): PageHelp
    {
        return $this->app->make(PageHelp::class);
    }

    private function reader(): Authenticatable
    {
        return $this->actingAsAdmin(permissions: [Permissions::VIEW]);
    }

    private function documented(string $key = 'r/clients', string $body = "# Clients\n\nHow to keep clients. {{toc}}\n\nMore."): Page
    {
        $page = $this->page($this->space(), 'How to keep clients', $body);
        $this->help()->assign($page, $key);

        return $page;
    }

    public function test_a_card_has_the_title_the_first_paragraph_and_the_address_of_the_page(): void
    {
        $user = $this->reader();
        $this->documented();

        $this->assertSame([
            'title' => 'How to keep clients',
            'text' => 'How to keep clients.',
            'url' => '/admin/screens/wiki-page?space=DOCS&slug=how-to-keep-clients',
        ], $this->help()->hint('r/clients', $user));
        $this->assertSame(['r/clients'], $this->help()->keys($user));
    }

    public function test_the_card_follows_the_page_the_moment_a_version_is_published(): void
    {
        $user = $this->reader();
        $page = $this->documented();
        $this->help()->hint('r/clients', $user);

        $this->editor()->publish($page, "A new first paragraph.\n\nOld one.", 'Keeping clients, 2nd edition');

        $card = $this->help()->hint('r/clients', $user);
        $this->assertSame('A new first paragraph.', $card['text'] ?? null);
        $this->assertSame('Keeping clients, 2nd edition', $card['title'] ?? null);
    }

    public function test_the_address_follows_the_path_of_the_panel(): void
    {
        $user = $this->reader();
        $this->documented();
        config(['admin.path' => '/back-office/']);

        $this->assertSame('/back-office/screens/wiki-page?space=DOCS&slug=how-to-keep-clients', $this->help()->hint('r/clients', $user)['url'] ?? null);
    }

    public function test_an_openapi_page_gives_a_title_and_no_text(): void
    {
        $user = $this->reader();
        $page = $this->page($this->space(), 'Clients API', '{"openapi":"3.0.0","info":{"title":"T","version":"1"},"paths":{}}', kind: PageKind::OpenApi);
        $this->help()->assign($page, 'r/clients');

        $this->assertSame(['title' => 'Clients API', 'text' => ''], array_intersect_key($this->help()->hint('r/clients', $user) ?? [], ['title' => 1, 'text' => 1]));
    }

    public function test_an_unknown_key_and_a_malformed_one_give_nothing(): void
    {
        $user = $this->reader();
        $this->documented();

        $this->assertNull($this->help()->hint('r/orders', $user));
        $this->assertNull($this->help()->hint('', $user));
        $this->assertNull($this->help()->hint("r/clients\n", $user));
        $this->assertNull($this->help()->hint('r/clients%', $user));
    }

    public function test_a_page_hidden_by_a_restriction_gives_no_card_and_no_key(): void
    {
        $listed = $this->reader();
        $page = $this->documented();
        $other = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $this->app->make(PageRestrictions::class)->set($page, RestrictionType::View, ['user:'.$listed->getAuthIdentifier()]);

        $this->assertNull($this->help()->hint('r/clients', $other));
        $this->assertSame([], $this->help()->keys($other));
        $this->assertSame('How to keep clients', $this->help()->hint('r/clients', $listed)['title'] ?? null);
        $this->assertSame(['r/clients'], $this->help()->keys($listed));
    }

    public function test_a_page_of_a_space_the_user_may_not_see_gives_nothing(): void
    {
        config(['admin-wiki.access' => RestrictedAccess::class]);
        $user = $this->reader();
        $owner = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $space = $this->app->make(PageTree::class)->createSpace('PRIV', 'Private', \Dskripchenko\LaravelAdminWiki\Enums\SpaceType::Personal, null, $owner);
        $page = $this->page($space, 'Private notes', 'Secret first paragraph.');
        $this->help()->assign($page, 'r/clients');

        $this->assertNull($this->help()->hint('r/clients', $user));
        $this->assertSame([], $this->help()->keys($user));
        $this->assertSame('Secret first paragraph.', $this->help()->hint('r/clients', $owner)['text'] ?? null);
    }

    public function test_a_host_rule_stricter_for_one_page_than_for_the_list_still_holds(): void
    {
        $this->app->scoped(WikiAccess::class, static fn (): WikiAccess => new class extends PermissiveAccess
        {
            public function canView(?Authenticatable $user, Space $space): bool
            {
                return false;
            }
        });
        $user = $this->reader();
        $this->documented();

        $this->assertNull($this->help()->hint('r/clients', $user));
    }

    public function test_without_the_permission_to_open_the_wiki_there_is_no_card(): void
    {
        $this->documented();
        $blind = $this->actingAsAdmin(permissions: [Permissions::EDIT]);

        $this->assertNull($this->help()->hint('r/clients', $blind));
        $this->assertSame([], $this->help()->keys($blind));
    }

    public function test_a_guest_gets_nothing_even_when_a_user_is_signed_in(): void
    {
        $this->reader();
        $this->documented();

        $this->assertNull($this->help()->hint('r/clients', null));
        $this->assertSame([], $this->help()->keys(null));
    }

    public function test_trashed_and_archived_pages_give_nothing(): void
    {
        $user = $this->reader();
        $page = $this->documented();
        $this->tree()->archive($page);

        $this->assertNull($this->help()->hint('r/clients', $user));
        $this->assertSame([], $this->help()->keys($user));

        $this->tree()->archive($page, false);
        $this->assertNotNull($this->help()->hint('r/clients', $user));

        $this->tree()->trash($page);
        $this->assertNull($this->help()->hint('r/clients', $user));
        $this->assertSame([], $this->help()->keys($user));
    }

    public function test_a_first_draft_under_review_gives_nothing_until_it_is_approved(): void
    {
        $user = $this->reader();
        $space = $this->space();
        $space->forceFill(['review_required' => true])->save();
        $page = $this->page($space, 'Rules of review', 'Unapproved text.');
        $this->help()->assign($page, 'r/clients');
        $this->assertSame(PageStatus::Draft, $page->fresh()?->status);

        $this->assertNull($this->help()->hint('r/clients', $user));
        $this->assertSame([], $this->help()->keys($user));

        $this->editor()->setStatus($page, PageStatus::Published);
        $this->assertSame('Unapproved text.', $this->help()->hint('r/clients', $user)['text'] ?? null);
    }

    public function test_an_edit_waiting_for_approval_does_not_change_the_card(): void
    {
        $user = $this->reader();
        $space = $this->space();
        $space->forceFill(['review_required' => true])->save();
        $page = $this->page($space, 'Rules of review', 'Approved text.');
        $this->editor()->setStatus($page, PageStatus::Published);
        $this->help()->assign($page, 'r/clients');

        $result = $this->editor()->publish($page, 'Edited text, not approved yet.');

        $this->assertTrue($result->pending);
        $this->assertSame('Approved text.', $this->help()->hint('r/clients', $user)['text'] ?? null);
    }

    public function test_keys_come_in_order_and_are_capped(): void
    {
        $user = $this->reader();
        $space = $this->space();
        foreach (['settings/mail', 'dashboard', 'r/orders', 'screens/mascot', 'r/clients'] as $key) {
            $this->help()->assign($this->page($space, 'Help '.$key, 'Text'), $key);
        }

        $this->assertSame(['dashboard', 'r/clients', 'r/orders', 'screens/mascot', 'settings/mail'], $this->help()->keys($user));
        $this->assertSame(['dashboard', 'r/clients'], $this->help()->keys($user, 2));
        $this->assertSame(200, PageHelp::MAX_KEYS);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badKeys(): iterable
    {
        yield 'no prefix' => ['clients'];
        yield 'an unknown prefix' => ['x/clients'];
        yield 'nothing after the prefix' => ['r/'];
        yield 'a space' => ['r/a b'];
        yield 'a query string' => ['r/clients?page=2'];
        yield 'a record id path' => ['r/clients/5'];
        yield 'a prefix in capitals' => ['R/clients'];
        yield 'a traversal' => ['r/../x'];
        yield 'too long' => ['r/'.str_repeat('a', 64)];
        yield 'a line break inside' => ["r/cli\nents"];
    }

    #[DataProvider('badKeys')]
    public function test_a_malformed_key_is_refused_and_the_page_is_left_alone(string $key): void
    {
        $page = $this->page($this->space(), 'Help', 'Text');

        try {
            $this->help()->assign($page, $key);
            $this->fail('The key was accepted.');
        } catch (WikiException) {
            $this->assertNull($page->fresh()?->help_key);
        }
    }

    public function test_the_key_is_set_changed_and_cleared(): void
    {
        $page = $this->page($this->space(), 'Help', 'Text');

        $this->assertSame('r/clients', $this->help()->assign($page, '  r/clients '));
        $this->assertSame('r/clients', $page->fresh()?->help_key);
        $this->assertSame('r/clients', $this->help()->assign($page, 'r/clients'), 'the same key again is no conflict');
        $this->assertSame('settings/mail', $this->help()->assign($page, 'settings/mail'));
        $this->assertNull($this->help()->assign($page, ''));
        $this->assertNull($page->fresh()?->help_key);
        $this->assertNull($this->help()->assign($page, null));
    }

    public function test_one_key_belongs_to_one_page_even_when_its_page_is_in_the_trash(): void
    {
        $space = $this->space();
        $first = $this->page($space, 'First', 'Text');
        $second = $this->page($space, 'Second', 'Text');
        $this->help()->assign($first, 'r/clients');

        try {
            $this->help()->assign($second, 'r/clients');
            $this->fail('The key was given twice.');
        } catch (WikiException $e) {
            $this->assertSame('Ключ :key уже занят другой страницей', $e->getMessage());
        }

        $this->tree()->trash($first);
        $this->expectException(WikiException::class);
        $this->help()->assign($second, 'r/clients');
    }

    public function test_the_database_keeps_the_key_unique_too(): void
    {
        $space = $this->space();
        $first = $this->page($space, 'First', 'Text');
        $second = $this->page($space, 'Second', 'Text');
        $first->forceFill(['help_key' => 'r/clients'])->save();

        $this->expectException(UniqueConstraintViolationException::class);
        $second->forceFill(['help_key' => 'r/clients'])->save();
    }

    public function test_a_page_in_the_trash_takes_no_key(): void
    {
        $page = $this->page($this->space(), 'Help', 'Text');
        $this->tree()->trash($page);

        $this->expectException(WikiException::class);
        $this->help()->assign($page->fresh() ?? $page, 'r/clients');
    }

    public function test_a_copy_does_not_take_the_key_of_the_original(): void
    {
        $space = $this->space();
        $page = $this->page($space, 'Help', 'Text');
        $this->help()->assign($page, 'r/clients');

        $copy = $this->tree()->copy($page, null);

        $this->assertNull($copy->fresh()?->help_key);
        $this->assertSame('r/clients', $page->fresh()?->help_key);
    }
}
