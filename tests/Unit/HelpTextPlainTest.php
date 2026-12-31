<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Support\HelpText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HelpTextPlainTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'a block to a line' => ["# Clients\n\nThe text.\n\n- one\n- two\n1. three", "Clients\nThe text.\none\ntwo\nthree"];
        yield 'lines of one paragraph stay separate lines' => ["One line\nand the next.", "One line\nand the next."];
        yield 'a table row keeps its cells' => ["| Key | Meaning |\n|:---|---:|\n| a | b |", "Key; Meaning\na; b"];
        yield 'fenced code is dropped' => ["Before\n\n```php\necho 1;\n```\n\nAfter", "Before\nAfter"];
        yield 'a tilde fence is dropped' => ["Before\n~~~\nsecret\n~~~\nAfter", "Before\nAfter"];
        yield 'an unclosed fence drops the rest' => ["Before\n```\nnever closed\nthe rest", 'Before'];
        yield 'block macros are dropped' => ["{{toc}}\n\nThe text.\n\n{{children}}", 'The text.'];
        yield 'inline macros are removed' => ['Open {{include:Rules}} now.', 'Open now.'];
        yield 'a comment is dropped' => ["<!-- note -->\nThe text.", 'The text.'];
        yield 'a comment over several lines is dropped' => ["<!-- a\nb secret\nc -->\nThe text.", 'The text.'];
        yield 'rules and setext marks are dropped' => ["Clients\n=======\n\n---\n\nMore\n----\n\nThe text.", "Clients\nMore\nThe text."];
        yield 'links keep their text, images go' => ['See [the rules](https://example.test/r) ![logo](l.png) and [more][ref].', 'See the rules and more.'];
        yield 'emphasis, code marks and tags go' => ['**Bold** `code` <b>tag</b> &amp; more', 'Bold code tag & more'];
        yield 'a quote loses its mark' => ["> Note\n> more", "Note\nmore"];
        yield 'Windows line breaks' => ["First.\r\n\r\nSecond.", "First.\nSecond."];
        yield 'an empty page' => ['', ''];
        yield 'macros only' => ["{{toc}}\n{{children}}", ''];
    }

    #[DataProvider('pages')]
    public function test_a_page_as_plain_text(string $markdown, string $expected): void
    {
        $this->assertSame($expected, HelpText::plain($markdown));
    }

    public function test_a_short_text_is_returned_whole(): void
    {
        $this->assertSame('A short text.', HelpText::around('A short text.', null, 100));
        $this->assertSame('A short text.', HelpText::around('A short text.', 5, 100));
    }

    public function test_the_start_of_a_long_text_ends_with_an_ellipsis(): void
    {
        $out = HelpText::around(str_repeat('word ', 500), null, 100);

        $this->assertLessThanOrEqual(100, mb_strlen($out));
        $this->assertStringEndsWith('…', $out);
        $this->assertStringStartsNotWith('…', $out);
    }

    public function test_a_stretch_begins_before_the_position_at_the_start_of_a_word(): void
    {
        $text = implode(' ', array_map(static fn (int $i): string => sprintf('w%04d', $i), range(1, 400)));
        $at = mb_strpos($text, 'w0100');
        $this->assertIsInt($at);

        $out = HelpText::around($text, $at, 200);

        $this->assertLessThanOrEqual(200, mb_strlen($out));
        $this->assertStringStartsWith('…w0092 ', $out);
        $this->assertStringContainsString('w0100', $out);
        $this->assertStringEndsWith('…', $out);
    }

    public function test_a_position_near_the_start_begins_at_the_start(): void
    {
        $text = str_repeat('word ', 500);

        $this->assertStringStartsNotWith('…', HelpText::around($text, 10, 200));
    }

    public function test_the_tail_of_a_text_has_no_closing_ellipsis(): void
    {
        $text = implode(' ', array_map(static fn (int $i): string => sprintf('w%04d', $i), range(1, 100)));
        $at = mb_strpos($text, 'w0095');
        $this->assertIsInt($at);

        $out = HelpText::around($text, $at, 400);

        $this->assertStringStartsWith('…', $out);
        $this->assertStringEndsWith('w0100', $out);
    }
}
