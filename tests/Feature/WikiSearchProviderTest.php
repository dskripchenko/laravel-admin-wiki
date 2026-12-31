<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdmin\Admin;
use Dskripchenko\LaravelAdmin\Panel\Panels;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Dskripchenko\LaravelAdminWiki\Tests\Fixtures\RestrictedAccess;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Testing\TestResponse;

final class WikiSearchProviderTest extends TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function wikiGroups(TestResponse $response): array
    {
        return array_values(array_filter(
            (array) $response->assertOk()->json('payload.groups'),
            static fn (array $group): bool => $group['slug'] === 'provider.wiki',
        ));
    }

    public function test_a_person_finds_only_what_the_wiki_shows_them(): void
    {
        config(['admin-wiki.access' => RestrictedAccess::class]);
        $reader = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $owner = $this->actingAsAdmin(permissions: [Permissions::VIEW]);

        $open = $this->space();
        $closed = $this->app->make(\Dskripchenko\LaravelAdminWiki\Services\PageTree::class)->createSpace('PRIV', 'Private', SpaceType::Personal, null, $owner);
        $visible = $this->page($open, 'Общий регламент отпусков', 'Открытый текст.');
        $this->page($closed, 'Общий регламент закрытого пространства', 'Секрет.');
        $restricted = $this->page($open, 'Общий регламент закрытой страницы', 'Секрет.');
        $this->app->make(PageRestrictions::class)->set($restricted, RestrictionType::View, ['user:99999']);

        $this->actingAs($reader, Panels::current()->guard);
        $response = $this->getJson('/api/admin/system/search?q='.rawurlencode('регламент'));

        $groups = $this->wikiGroups($response);
        $this->assertCount(1, $groups);
        $this->assertSame('Wiki', $groups[0]['label'], 'the source string, translated for the language of the request');
        $this->assertSame([['title' => 'Общий регламент отпусков', 'subtitle' => 'Documentation']], array_map(
            static fn (array $item): array => ['title' => $item['title'], 'subtitle' => $item['subtitle']],
            $groups[0]['items'],
        ));
        $this->assertSame('/screens/wiki-page?space=DOCS&slug='.rawurlencode($visible->slug), $groups[0]['items'][0]['url'], 'the address of the router, without the path of the panel');
        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('закрытого пространства', $body);
        $this->assertStringNotContainsString('закрытой страницы', $body);
        $this->assertStringNotContainsString('PRIV', $body);
    }

    public function test_a_person_who_may_not_open_the_wiki_gets_no_group(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $this->page($this->space(), 'Общий регламент отпусков', 'Текст.');

        $this->actingAsAdmin(permissions: [Permissions::EDIT]);

        $this->assertSame([], $this->wikiGroups($this->getJson('/api/admin/system/search?q='.rawurlencode('регламент'))));
    }

    public function test_the_text_of_the_current_version_is_searched_after_the_titles(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $space = $this->space();
        $inText = $this->page($space, 'Onboarding', 'Ask about the parking pass first.');
        $this->page($space, 'The parking lot', 'Where to park.');
        $this->editor()->publish($inText, 'The pass is issued at the desk.');
        $old = $this->page($space, 'Archive of rules', 'parking was banned.');
        $this->editor()->publish($old, 'Everything is allowed.');

        $titles = array_column($this->wikiGroups($this->getJson('/api/admin/system/search?q=parking'))[0]['items'] ?? [], 'title');

        $this->assertSame(['The parking lot'], $titles, 'a word that left the text with an old version finds nothing');
        $this->assertSame(['Onboarding'], array_column($this->wikiGroups($this->getJson('/api/admin/system/search?q=desk'))[0]['items'], 'title'));
    }

    public function test_archived_pages_and_first_drafts_under_review_are_not_found(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $open = $this->space();
        $this->tree()->archive($this->page($open, 'Policy archived', 'Text'));
        $review = $this->space('REV', 'Reviewed');
        $review->forceFill(['review_required' => true])->save();
        $draft = $this->page($review, 'Policy draft', 'Text');
        $this->page($open, 'Policy current', 'Text');

        $this->assertSame(['Policy current'], array_column($this->wikiGroups($this->getJson('/api/admin/system/search?q=policy'))[0]['items'], 'title'));

        $this->editor()->setStatus($draft, PageStatus::Published);
        $this->assertSame(['Policy current', 'Policy draft'], array_column($this->wikiGroups($this->getJson('/api/admin/system/search?q=policy'))[0]['items'], 'title'));
    }

    public function test_the_wildcards_of_the_query_are_searched_as_text(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $space = $this->space();
        $this->page($space, 'Discount 100% sure', 'Text');
        $this->page($space, 'Plain page', 'Text');
        $this->page($space, 'Under_score', 'Text');
        $this->page($space, 'Underscore', 'Text');

        $this->assertSame(['Discount 100% sure'], array_column($this->wikiGroups($this->getJson('/api/admin/system/search?q='.rawurlencode('100%')))[0]['items'], 'title'));
        $this->assertSame(['Under_score'], array_column($this->wikiGroups($this->getJson('/api/admin/system/search?q=er_s'))[0]['items'], 'title'));
        $this->assertSame([], $this->wikiGroups($this->getJson('/api/admin/system/search?q='.rawurlencode('%%'))));
    }

    public function test_the_group_shows_five_pages_and_tells_there_are_more(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $space = $this->space();
        foreach (range(1, 7) as $i) {
            $this->page($space, 'Guide '.$i, 'Text');
        }

        $group = $this->wikiGroups($this->getJson('/api/admin/system/search?q=guide'))[0];

        $this->assertCount(5, $group['items']);
        $this->assertTrue($group['hasMore']);
    }

    public function test_a_query_of_one_character_finds_nothing(): void
    {
        $user = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $this->page($this->space(), 'Alpha', 'Text');

        $this->assertSame([], \Dskripchenko\LaravelAdminWiki\Support\WikiSearch::search('a', $user));
        $this->assertSame([], \Dskripchenko\LaravelAdminWiki\Support\WikiSearch::search('alpha', null));
    }

    public function test_the_provider_is_registered_with_the_panel(): void
    {
        $keys = array_map(static fn ($provider): string => $provider->key(), $this->app->make(Admin::class)->getSearchProviders());

        $this->assertContains('wiki', $keys);
    }
}
