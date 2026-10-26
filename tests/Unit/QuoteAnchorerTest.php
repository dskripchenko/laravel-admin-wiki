<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Anchoring\QuoteAnchorer;
use Dskripchenko\LaravelAdminWiki\Anchoring\TextQuoteSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuoteAnchorerTest extends TestCase
{
    private QuoteAnchorer $anchorer;

    protected function setUp(): void
    {
        $this->anchorer = new QuoteAnchorer(8);
    }

    public function test_describe_takes_context_around_a_range(): void
    {
        $selector = $this->anchorer->describe('The quick brown fox jumps', 10, 15);

        $this->assertSame('brown', $selector->exact);
        $this->assertSame('e quick ', $selector->prefix);
        $this->assertSame(' fox jum', $selector->suffix);
        $this->assertSame(10, $selector->start);
        $this->assertSame(15, $selector->end());
    }

    public function test_describe_clamps_at_the_edges_of_the_text(): void
    {
        $selector = $this->anchorer->describe('abc', -5, 99);

        $this->assertSame('abc', $selector->exact);
        $this->assertSame('', $selector->prefix);
        $this->assertSame('', $selector->suffix);
        $this->assertSame(0, $selector->start);
    }

    public function test_positions_are_code_points(): void
    {
        $text = 'Привет 👋 мир, привет снова';
        $selector = $this->anchorer->describe($text, 9, 12);

        $this->assertSame('мир', $selector->exact);
        $this->assertSame('ривет 👋 ', $selector->prefix);

        $match = $this->anchorer->locate('Ёж. '.$text, $selector);
        $this->assertNotNull($match);
        $this->assertSame(13, $match->start);
        $this->assertSame(16, $match->end);
        $this->assertSame('мир', $match->quote);
    }

    public function test_an_unchanged_text_finds_the_same_place(): void
    {
        $text = "# Title\n\nDeploy with `make release`.\n";
        $selector = $this->anchorer->describe($text, 9, 15);

        $match = $this->anchorer->locate($text, $selector);

        $this->assertNotNull($match);
        $this->assertSame([9, 15, 'Deploy', true, 1], [$match->start, $match->end, $match->quote, $match->exact, $match->candidates]);
    }

    public function test_text_inserted_before_shifts_the_anchor(): void
    {
        $old = "Intro.\n\nRun the migrations first.";
        $selector = $this->anchorer->select($old, 'the migrations');
        $this->assertNotNull($selector);

        $match = $this->anchorer->locate("A new paragraph.\n\nIntro.\n\nRun the migrations first.", $selector);

        $this->assertNotNull($match);
        $this->assertSame(30, $match->start);
        $this->assertSame("o.\n\nRun ", $match->selector->prefix);
        $this->assertSame(30, $match->selector->start, 'the refreshed selector carries the new start');
    }

    public function test_a_repeated_quote_is_told_apart_by_its_prefix(): void
    {
        $text = "Staging: set TIMEOUT to 30.\nProduction: set TIMEOUT to 60.";
        $selector = new TextQuoteSelector('TIMEOUT', 'uction: set ', '');

        $match = $this->anchorer->locate($text, $selector);

        $this->assertNotNull($match);
        $this->assertSame(2, $match->candidates);
        $this->assertSame(44, $match->start);
    }

    public function test_a_repeated_quote_is_told_apart_by_its_suffix(): void
    {
        $text = 'Use foo here. Use foo there.';
        $match = $this->anchorer->locate($text, new TextQuoteSelector('foo', '', ' there'));

        $this->assertNotNull($match);
        $this->assertSame(18, $match->start);
    }

    public function test_context_outweighs_the_remembered_start(): void
    {
        $text = 'Use foo here. Use foo there.';
        $match = $this->anchorer->locate($text, new TextQuoteSelector('foo', 'Use ', ' there', 4));

        $this->assertNotNull($match);
        $this->assertSame(18, $match->start);
    }

    public function test_a_tie_goes_to_the_occurrence_nearest_the_remembered_start(): void
    {
        $text = 'note. note. note. note.';

        $this->assertSame(12, $this->anchorer->locate($text, new TextQuoteSelector('note', '', '', 11))?->start);
        $this->assertSame(0, $this->anchorer->locate($text, new TextQuoteSelector('note'))?->start, 'no hint: the first one');
    }

    public function test_the_hint_breaks_ties_after_both_sides_of_the_context_were_edited(): void
    {
        $old = 'alpha: value. beta: value. gamma: value.';
        $selector = $this->anchorer->describe($old, 20, 25);
        $this->assertSame('value', $selector->exact);

        // Every context was rewritten, the quote survived three times.
        $match = $this->anchorer->locate('A — value; B — value; C — value', $selector);

        $this->assertNotNull($match);
        $this->assertSame(15, $match->start);
    }

    public function test_overlapping_occurrences_are_all_candidates(): void
    {
        $match = $this->anchorer->locate('aaaa', new TextQuoteSelector('aaa', 'a', ''));

        $this->assertNotNull($match);
        $this->assertSame(2, $match->candidates);
        $this->assertSame(1, $match->start);
    }

    public function test_a_unique_quote_is_found_even_when_its_context_changed_completely(): void
    {
        $selector = new TextQuoteSelector('exponential backoff', 'retries use ', ' with jitter', 120);

        $match = $this->anchorer->locate("## Retries\n\nWe rely on exponential backoff.", $selector);

        $this->assertNotNull($match);
        $this->assertSame(23, $match->start);
        $this->assertSame('rely on ', $match->selector->prefix);
    }

    public function test_reflowed_whitespace_still_matches_but_not_exactly(): void
    {
        $selector = new TextQuoteSelector("the service\nrestarts on failure", 'Then ', '.');

        $match = $this->anchorer->locate("Then the service restarts\n  on failure.", $selector);

        $this->assertNotNull($match);
        $this->assertFalse($match->exact);
        $this->assertSame("the service restarts\n  on failure", $match->quote);
        $this->assertSame(5, $match->start);
        $this->assertSame(5 + mb_strlen($match->quote), $match->end);
        $this->assertSame($match->quote, $match->selector->exact, 'the refreshed selector quotes the text as it is now');
    }

    public function test_regex_characters_in_a_relaxed_quote_are_literal(): void
    {
        $match = $this->anchorer->locate('call f(x)  *  [y]+ now', new TextQuoteSelector('f(x) * [y]+'));

        $this->assertNotNull($match);
        $this->assertSame(5, $match->start);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function gone(): iterable
    {
        yield 'deleted' => ['Nothing to see here.', 'the migrations'];
        yield 'reworded' => ['Run the database migrations first.', 'the migrations'];
        yield 'case changed' => ['Run The Migrations first.', 'the migrations'];
        yield 'empty text' => ['', 'the migrations'];
        yield 'whitespace quote' => ['Run the migrations first.', " \n "];
    }

    #[DataProvider('gone')]
    public function test_a_quote_that_is_gone_is_not_found(string $text, string $quote): void
    {
        $this->assertNull($this->anchorer->locate($text, new TextQuoteSelector($quote, 'Run ', ' first', 4)));
        $this->assertNull($this->anchorer->select($text, $quote));
    }

    public function test_select_picks_the_occurrence_nearest_to_the_given_offset(): void
    {
        $text = "TODO: one\nTODO: two\nTODO: three";

        $selector = $this->anchorer->select($text, 'TODO', near: 12);

        $this->assertNotNull($selector);
        $this->assertSame(10, $selector->start);
        $this->assertSame("one\n", mb_substr($selector->prefix, -4));
        $this->assertSame(': two', mb_substr($selector->suffix, 0, 5));
    }

    public function test_a_round_trip_through_several_versions(): void
    {
        $v1 = "## Setup\n\nInstall PHP 8.2.\n\n## Deploy\n\nInstall PHP 8.2 on the server.";
        $selector = $this->anchorer->select($v1, 'Install PHP 8.2', prefix: "## Deploy\n\n");
        $this->assertNotNull($selector);
        $this->assertSame(39, $selector->start);

        $v2 = "## Setup\n\nInstall PHP 8.3.\n\n## Deploy\n\nFirst, back up.\n\nInstall PHP 8.2 on the server.";
        $m2 = $this->anchorer->locate($v2, $selector);
        $this->assertNotNull($m2);
        $this->assertSame(56, $m2->start, 'the only remaining occurrence');

        $v3 = "## Deploy\n\nInstall PHP 8.4 on the server.";
        $this->assertNull($this->anchorer->locate($v3, $m2->selector), 'orphaned once the quote changes');
    }
}
