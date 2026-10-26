<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Diff\ThreeWayMerge;
use PHPUnit\Framework\TestCase;

final class ThreeWayMergeTest extends TestCase
{
    private const BASE = "intro\n\none\ntwo\nthree\n\noutro";

    public function test_changes_in_different_places_merge_cleanly(): void
    {
        $ours = str_replace('one', 'ONE', self::BASE);
        $theirs = str_replace('outro', 'the end', self::BASE)."\nappendix";

        $result = (new ThreeWayMerge)->merge(self::BASE, $ours, $theirs);

        $this->assertTrue($result->isClean());
        $this->assertSame("intro\n\nONE\ntwo\nthree\n\nthe end\nappendix", $result->text);
    }

    public function test_the_same_change_on_both_sides_is_not_a_conflict(): void
    {
        $both = str_replace('two', 'TWO', self::BASE);

        $result = (new ThreeWayMerge)->merge(self::BASE, $both, $both);

        $this->assertTrue($result->isClean());
        $this->assertSame($both, $result->text);
    }

    public function test_a_deletion_and_an_unrelated_insertion_merge(): void
    {
        $ours = str_replace("two\n", '', self::BASE);
        $theirs = str_replace('intro', "intro\nmore intro", self::BASE);

        $result = (new ThreeWayMerge)->merge(self::BASE, $ours, $theirs);

        $this->assertTrue($result->isClean());
        $this->assertSame("intro\nmore intro\n\none\nthree\n\noutro", $result->text);
    }

    public function test_overlapping_changes_conflict_with_both_sides(): void
    {
        $ours = str_replace('two', 'two (ours)', self::BASE);
        $theirs = str_replace('two', 'two (theirs)', self::BASE);

        $result = (new ThreeWayMerge)->merge(self::BASE, $ours, $theirs, 'mine', 'v3');

        $this->assertFalse($result->isClean());
        $this->assertSame([['base' => 'two', 'ours' => 'two (ours)', 'theirs' => 'two (theirs)']], $result->conflicts);
        $this->assertSame("intro\n\none\n<<<<<<< mine\ntwo (ours)\n=======\ntwo (theirs)\n>>>>>>> v3\nthree\n\noutro", $result->text);
    }

    public function test_insertions_at_the_same_place_conflict(): void
    {
        $result = (new ThreeWayMerge)->merge('a', "a\nb", "a\nc");

        $this->assertFalse($result->isClean());
        $this->assertSame([['base' => '', 'ours' => 'b', 'theirs' => 'c']], $result->conflicts);
    }

    public function test_an_unchanged_side_takes_the_other(): void
    {
        $theirs = "completely\nrewritten";

        $result = (new ThreeWayMerge)->merge(self::BASE, self::BASE, $theirs);

        $this->assertTrue($result->isClean());
        $this->assertSame($theirs, $result->text);
    }
}
