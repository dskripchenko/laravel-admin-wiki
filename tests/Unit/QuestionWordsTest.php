<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Support\QuestionWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuestionWordsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function questions(): iterable
    {
        yield 'English, without the words of a question' => ['How do I keep clients?', ['keep', 'clients']];
        yield 'Russian' => ['Как настроить права доступа для редактора?', ['настроить', 'права', 'доступа', 'редактора']];
        yield 'German' => ['Wie kann ich ein Konto löschen?', ['konto', 'löschen']];
        yield 'case and repeats are folded' => ['Clients clients CLIENTS', ['clients']];
        yield 'short words are dropped' => ['to be or no', []];
        yield 'only words of a question' => ['What is the how and why', []];
        yield 'an empty question' => ['', []];
        yield 'only punctuation' => ['?! ... --', []];
        yield 'Chinese gives the pairs of neighbours' => ['如何设置权限', ['如何', '何设', '设置', '置权', '权限']];
        yield 'a single Han character is dropped' => ['我 a 的', []];
        yield 'Chinese among other words' => ['enable 双因素认证 now', ['enable', '双因', '因素', '素认', '认证', 'now']];
        yield 'pattern characters never survive' => ["100%_ 'or' 1=1; drop table--", ['100', 'drop', 'table']];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('questions')]
    public function test_the_words_worth_looking_for(string $question, array $expected): void
    {
        $this->assertSame($expected, QuestionWords::of($question));
    }

    public function test_at_most_eight_words_in_the_order_they_came(): void
    {
        $words = QuestionWords::of('alpha bravo charlie delta echo foxtrot golf hotel india juliet');

        $this->assertSame(['alpha', 'bravo', 'charlie', 'delta', 'echo', 'foxtrot', 'golf', 'hotel'], $words);
        $this->assertCount(QuestionWords::MAX_WORDS, $words);
    }

    public function test_a_pasted_text_is_read_only_at_its_start(): void
    {
        $text = 'first '.str_repeat('filler ', 5000).'last';

        $this->assertSame(['first', 'filler'], QuestionWords::of($text));
    }
}
