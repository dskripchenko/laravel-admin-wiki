<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Diff\Differ;
use PHPUnit\Framework\TestCase;

final class DifferTest extends TestCase
{
    public function test_identical_texts_have_no_hunks(): void
    {
        $diff = (new Differ)->diff("a\nb\n", "a\r\nb");

        $this->assertTrue($diff->isEmpty());
        $this->assertSame('', $diff->unified());
    }

    public function test_a_changed_line_gets_word_segments_and_a_unified_form(): void
    {
        $old = "# Title\n\nThe quick brown fox\njumps over\nthe dog\n";
        $new = "# Title\n\nThe quick red fox\njumps over\nthe lazy dog\nand runs\n";

        $diff = (new Differ(context: 1))->diff($old, $new);

        $this->assertSame(3, $diff->added);
        $this->assertSame(2, $diff->removed);
        $this->assertCount(1, $diff->hunks);
        $lines = $diff->hunks[0]->lines;
        $this->assertSame(['context', 'remove', 'add', 'context', 'remove', 'add', 'add'], array_map(fn ($l) => $l->type, $lines));
        $this->assertSame([
            ['type' => 'equal', 'text' => 'The quick '],
            ['type' => 'remove', 'text' => 'brown'],
            ['type' => 'equal', 'text' => ' fox'],
        ], $lines[1]->segments);
        $this->assertSame([
            ['type' => 'equal', 'text' => 'The quick '],
            ['type' => 'add', 'text' => 'red'],
            ['type' => 'equal', 'text' => ' fox'],
        ], $lines[2]->segments);
        $this->assertNull($lines[6]->segments, 'an added line with no removed partner has no segments');

        $this->assertSame(<<<'DIFF'
            --- v1
            +++ v2
            @@ -2,4 +2,5 @@
             
            -The quick brown fox
            +The quick red fox
             jumps over
            -the dog
            +the lazy dog
            +and runs

            DIFF, $diff->unified('v1', 'v2'));
    }

    public function test_distant_changes_make_separate_hunks_with_line_numbers(): void
    {
        $old = implode("\n", range(1, 20));
        $new = str_replace(["\n3\n", "\n18\n"], ["\nthree\n", "\n18\n18.5\n"], $old);

        $diff = (new Differ(context: 2))->diff($old, $new);

        $this->assertCount(2, $diff->hunks);
        $this->assertSame('@@ -1,5 +1,5 @@', $diff->hunks[0]->header());
        $this->assertSame('@@ -17,4 +17,5 @@', $diff->hunks[1]->header());
        $array = $diff->toArray();
        $this->assertSame(['type' => 'add', 'old' => null, 'new' => 19, 'text' => '18.5', 'segments' => null], $array['hunks'][1]['lines'][2]);
    }

    public function test_words_of_any_script_are_compared_whole(): void
    {
        $words = (new Differ)->words('Привет, мир', 'Привет, вики');

        $this->assertSame([['type' => 'equal', 'text' => 'Привет, '], ['type' => 'remove', 'text' => 'мир']], $words['old']);
        $this->assertSame([['type' => 'equal', 'text' => 'Привет, '], ['type' => 'add', 'text' => 'вики']], $words['new']);
    }

    public function test_an_empty_side(): void
    {
        $diff = (new Differ)->diff('', "one\ntwo");

        $this->assertSame('@@ -0,0 +1,2 @@', $diff->hunks[0]->header());
        $this->assertSame(2, $diff->added);
    }
}
