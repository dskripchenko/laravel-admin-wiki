<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Access\PermissiveAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageHelp;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Dskripchenko\LaravelAdminWiki\Services\PageTree;
use Dskripchenko\LaravelAdminWiki\Tests\Fixtures\RestrictedAccess;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;

final class PagePassagesTest extends TestCase
{
    private function help(): PageHelp
    {
        return $this->app->make(PageHelp::class);
    }

    private function reader(): Authenticatable
    {
        return $this->actingAsAdmin(permissions: [Permissions::VIEW]);
    }

    /**
     * @return list<string>
     */
    private function titles(string $question, ?Authenticatable $user, int $limit = 5): array
    {
        return array_column($this->help()->passages($question, $user, $limit), 'title');
    }

    public function test_a_page_with_the_words_of_the_question_gives_a_passage(): void
    {
        $user = $this->reader();
        $this->page($this->space(), 'Keeping clients', "# Keeping clients\n\nA client leaves when nobody answers a call within a day.\n\n{{toc}}");

        $passages = $this->help()->passages('How do I keep clients?', $user);

        $this->assertSame([[
            'title' => 'Keeping clients',
            'text' => "Keeping clients\nA client leaves when nobody answers a call within a day.",
            'url' => '/admin/screens/wiki-page?space=DOCS&slug=keeping-clients',
        ]], $passages);
    }

    public function test_the_page_with_more_of_the_words_comes_first(): void
    {
        $user = $this->reader();
        $space = $this->space();
        $this->page($space, 'Refunds', 'Money goes back to the card.');
        $this->page($space, 'Cards', 'A refund of a card payment takes three days.');
        $this->page($space, 'Shipping', 'Nothing about it.');

        $this->assertSame(['Cards', 'Refunds'], $this->titles('refund card payment', $user));
    }

    public function test_a_word_in_the_title_counts_more_than_a_word_in_the_text(): void
    {
        $user = $this->reader();
        $space = $this->space();
        $this->page($space, 'Billing', 'Invoices are sent monthly.');
        $this->page($space, 'Invoices', 'Unrelated.');

        $this->assertSame(['Invoices', 'Billing'], $this->titles('invoices', $user));
    }

    public function test_the_case_of_the_question_does_not_matter(): void
    {
        $user = $this->reader();
        $this->page($this->space(), 'Clients', 'About clients.');

        $this->assertSame(['Clients'], $this->titles('CLIENTS', $user));
    }

    public function test_only_the_current_version_counts(): void
    {
        $user = $this->reader();
        $page = $this->page($this->space(), 'Rules', 'The alpha rule.');
        $this->editor()->publish($page, 'The beta rule.');

        $this->assertSame([], $this->titles('alpha', $user));
        $this->assertSame(['Rules'], $this->titles('beta', $user));
    }

    public function test_the_passage_is_plain_text_of_one_page_and_no_code_or_comment(): void
    {
        $user = $this->reader();
        $body = "Intro with [a link](https://example.test) and `code`.\n\n```php\nsecret_code();\n```\n\n<!-- hidden note -->\n\n| Key | Meaning |\n|---|---|\n| a | b |";
        $this->page($this->space(), 'Notes', $body);

        $text = $this->help()->passages('intro', $user)[0]['text'] ?? '';

        $this->assertSame("Intro with a link and code.\nKey; Meaning\na; b", $text);
    }

    public function test_the_passage_is_cut_around_the_first_word_found(): void
    {
        $user = $this->reader();
        $body = str_repeat('Filler words about nothing in particular. ', 80)
            ."\n\nThe unicorn setting lives here.\n\n".str_repeat('More filler text. ', 120);
        $this->page($this->space(), 'Long page', $body);

        $text = $this->help()->passages('unicorn setting', $user)[0]['text'] ?? '';

        $this->assertLessThanOrEqual(PageHelp::PASSAGE_LIMIT, mb_strlen($text));
        $this->assertStringContainsString('The unicorn setting lives here.', $text);
        $this->assertMatchesRegularExpression('/^…(Filler|words|about|nothing|in|particular\.)\s/u', $text);
        $this->assertStringEndsWith('…', $text);
    }

    public function test_a_match_at_the_start_gives_the_start_of_the_page(): void
    {
        $user = $this->reader();
        $this->page($this->space(), 'Long page', "Opening line about unicorns.\n\n".str_repeat('Filler words about nothing. ', 200));

        $text = $this->help()->passages('unicorns', $user)[0]['text'] ?? '';

        $this->assertStringStartsWith('Opening line about unicorns.', $text);
        $this->assertLessThanOrEqual(PageHelp::PASSAGE_LIMIT, mb_strlen($text));
    }

    public function test_a_question_in_russian_finds_the_page(): void
    {
        $user = $this->reader();
        $this->page($this->space(), 'Права доступа', 'Настройка прав доступа редактора и наблюдателя.');

        $passages = $this->help()->passages('Как изменить доступа редактора?', $user);

        $this->assertSame(['Права доступа'], array_column($passages, 'title'));
        $this->assertSame('Настройка прав доступа редактора и наблюдателя.', $passages[0]['text']);
    }

    public function test_a_question_of_stop_words_and_short_words_finds_nothing(): void
    {
        $user = $this->reader();
        $this->page($this->space(), 'How to', 'What is it and how to do it.');

        $this->assertSame([], $this->help()->passages('How to?', $user));
        $this->assertSame([], $this->help()->passages('', $user));
        $this->assertSame([], $this->help()->passages('% _ !', $user));
    }

    public function test_a_pattern_character_is_not_a_pattern(): void
    {
        $user = $this->reader();
        $space = $this->space();
        $this->page($space, 'Percent', 'It is 100% sure.');
        $this->page($space, 'Other', 'Plain text.');

        $this->assertSame(['Percent'], $this->titles('sure%', $user));
        $this->assertSame([], $this->titles('%%%_', $user));
    }

    public function test_the_number_of_passages_follows_the_limit_and_is_capped(): void
    {
        $user = $this->reader();
        $space = $this->space();
        foreach (range(1, 12) as $i) {
            $this->page($space, 'Clients '.$i, 'About clients.');
        }

        $this->assertCount(5, $this->help()->passages('clients', $user));
        $this->assertCount(2, $this->help()->passages('clients', $user, 2));
        $this->assertSame([], $this->help()->passages('clients', $user, 0));
        $this->assertSame([], $this->help()->passages('clients', $user, -3));
        $this->assertCount(PageHelp::MAX_PASSAGES, $this->help()->passages('clients', $user, 99));
    }

    public function test_a_page_without_text_and_an_openapi_page_give_nothing(): void
    {
        $user = $this->reader();
        $space = $this->space();
        $this->page($space, 'Clients overview', "{{toc}}\n{{children}}");
        $this->page($space, 'Clients API', '{"openapi":"3.0.0","info":{"title":"Clients","version":"1"},"paths":{}}', kind: PageKind::OpenApi);

        $this->assertSame([], $this->help()->passages('clients', $user));
    }

    public function test_a_page_hidden_by_a_restriction_gives_nothing(): void
    {
        $listed = $this->reader();
        $page = $this->page($this->space(), 'Salaries', 'The salary table.');
        $other = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $this->app->make(PageRestrictions::class)->set($page, RestrictionType::View, ['user:'.$listed->getAuthIdentifier()]);

        $this->assertSame([], $this->help()->passages('salary', $other));
        $this->assertSame(['Salaries'], $this->titles('salary', $listed));
    }

    public function test_a_page_of_a_space_the_user_may_not_see_gives_nothing(): void
    {
        config(['admin-wiki.access' => RestrictedAccess::class]);
        $user = $this->reader();
        $owner = $this->actingAsAdmin(permissions: [Permissions::VIEW]);
        $space = $this->app->make(PageTree::class)->createSpace('PRIV', 'Private', \Dskripchenko\LaravelAdminWiki\Enums\SpaceType::Personal, null, $owner);
        $this->page($space, 'Private notes', 'Secret first paragraph.');

        $this->assertSame([], $this->help()->passages('secret', $user));
        $this->assertSame(['Private notes'], $this->titles('secret', $owner));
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
        $this->page($this->space(), 'Clients', 'About clients.');

        $this->assertSame([], $this->help()->passages('clients', $user));
    }

    public function test_without_the_permission_to_open_the_wiki_and_for_a_guest_there_is_nothing(): void
    {
        $this->page($this->space(), 'Clients', 'About clients.');
        $blind = $this->actingAsAdmin(permissions: [Permissions::EDIT]);

        $this->assertSame([], $this->help()->passages('clients', $blind));
        $this->assertSame([], $this->help()->passages('clients', null));
    }

    public function test_archived_and_trashed_pages_give_nothing(): void
    {
        $user = $this->reader();
        $page = $this->page($this->space(), 'Clients', 'About clients.');

        $this->tree()->archive($page);
        $this->assertSame([], $this->help()->passages('clients', $user));

        $this->tree()->archive($page, false);
        $this->assertSame(['Clients'], $this->titles('clients', $user));

        $this->tree()->trash($page);
        $this->assertSame([], $this->help()->passages('clients', $user));
    }

    public function test_a_first_draft_under_review_gives_nothing_until_it_is_approved(): void
    {
        $user = $this->reader();
        $space = $this->space();
        $space->forceFill(['review_required' => true])->save();
        $page = $this->page($space, 'Rules of review', 'Unapproved text.');
        $this->assertSame(PageStatus::Draft, $page->fresh()?->status);

        $this->assertSame([], $this->help()->passages('unapproved', $user));

        $this->editor()->setStatus($page, PageStatus::Published);
        $this->assertSame(['Rules of review'], $this->titles('unapproved', $user));
    }

    public function test_an_edit_waiting_for_approval_is_not_in_the_passage(): void
    {
        $user = $this->reader();
        $space = $this->space();
        $space->forceFill(['review_required' => true])->save();
        $page = $this->page($space, 'Rules of review', 'Approved text.');
        $this->editor()->setStatus($page, PageStatus::Published);

        $result = $this->editor()->publish($page, 'Edited text, not approved yet.');

        $this->assertTrue($result->pending);
        $this->assertSame([], $this->help()->passages('edited', $user));
        $this->assertSame('Approved text.', $this->help()->passages('approved', $user)[0]['text'] ?? null);
    }
}
