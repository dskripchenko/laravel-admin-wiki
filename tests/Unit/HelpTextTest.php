<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Support\HelpText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HelpTextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function paragraphs(): iterable
    {
        yield 'a plain first paragraph' => ["How to keep clients.\n\nSecond paragraph.", 'How to keep clients.'];
        yield 'lines of one paragraph are joined' => ["One line\nand the next.\n\nOther.", 'One line and the next.'];
        yield 'headings are skipped' => ["# Clients\n\n## Overview\n\nThe text.", 'The text.'];
        yield 'a setext heading is not a paragraph' => ["Clients\n=======\n\nThe text.", 'The text.'];
        yield 'block macros are skipped' => ["{{toc}}\n\n{{children}}\n\nThe text.", 'The text.'];
        yield 'inline macros are removed' => ['Open {{include:Rules}} the rules {{status:ok}}now.', 'Open the rules now.'];
        yield 'a paragraph of macros only is passed over' => ["{{include:Rules}} {{toc}}\n\nThe text.", 'The text.'];
        yield 'fenced code is skipped' => ["```php\necho 1;\n```\n\nThe text.", 'The text.'];
        yield 'an unclosed fence swallows the rest' => ["```\nnever closed\n\nthe rest", ''];
        yield 'a table is skipped' => ["| a | b |\n|---|---|\n| 1 | 2 |\n\nThe text.", 'The text.'];
        yield 'a rule is skipped' => ["---\n\nThe text.", 'The text.'];
        yield 'an indented block is skipped' => ["    code\n\nThe text.", 'The text.'];
        yield 'a comment is skipped' => ["<!-- note -->\n\nThe text.", 'The text.'];
        yield 'links keep their text' => ['See [the rules](https://example.test/rules) and [more][ref].', 'See the rules and more.'];
        yield 'images are dropped' => ['![logo](logo.png) The text.', 'The text.'];
        yield 'emphasis and code lose their marks' => ['**Bold**, _italic_, ~~gone~~ and `code`.', 'Bold, italic, gone and code.'];
        yield 'html tags are removed, entities decoded' => ['<b>Bold</b> &amp; <script>alert(1)</script> &lt;i&gt;x&lt;/i&gt;', 'Bold & alert(1) x'];
        yield 'a quote loses its mark' => ["> **Note** read this\n\nThe text.", 'Note read this'];
        yield 'a list item loses its bullet' => ["- first item\n- second item\n\nThe text.", 'first item second item'];
        yield 'Windows line breaks' => ["First.\r\n\r\nSecond.", 'First.'];
        yield 'an empty page' => ['', ''];
        yield 'only headings' => ["# A\n\n## B", ''];
    }

    #[DataProvider('paragraphs')]
    public function test_the_first_paragraph_as_plain_text(string $markdown, string $expected): void
    {
        $this->assertSame($expected, HelpText::firstParagraph($markdown, 280));
    }

    public function test_a_long_paragraph_is_cut_at_a_word_and_never_exceeds_the_limit(): void
    {
        $text = HelpText::firstParagraph(str_repeat('word ', 200), 280);

        $this->assertLessThanOrEqual(280, mb_strlen($text));
        $this->assertStringEndsWith('…', $text);
        $this->assertStringNotContainsString('wor…', $text, 'cut between words');
    }

    public function test_a_paragraph_of_exactly_the_limit_is_kept_whole(): void
    {
        $text = str_repeat('a', 280);

        $this->assertSame($text, HelpText::firstParagraph($text, 280));
        $this->assertSame(str_repeat('a', 279).'…', HelpText::firstParagraph($text.'a', 280));
    }

    public function test_the_limit_counts_characters_not_bytes(): void
    {
        $text = HelpText::firstParagraph(str_repeat('ж', 400), 280);

        $this->assertSame(280, mb_strlen($text));
        $this->assertStringEndsWith('…', $text);
    }
}
