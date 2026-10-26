<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Diff\Myers;
use PHPUnit\Framework\TestCase;

final class MyersTest extends TestCase
{
    public function test_the_script_rebuilds_both_sides_with_the_minimal_number_of_edits(): void
    {
        mt_srand(42);
        $myers = new Myers;
        for ($run = 0; $run < 300; $run++) {
            $a = self::random(mt_rand(0, 14));
            $b = self::random(mt_rand(0, 14));
            $ops = $myers->diff($a, $b);

            $rebuiltA = [];
            $rebuiltB = [];
            $edits = 0;
            foreach ($ops as [$op, $i, $j]) {
                if ($op !== Myers::INSERT) {
                    $rebuiltA[] = $a[(int) $i];
                }
                if ($op !== Myers::DELETE) {
                    $rebuiltB[] = $b[(int) $j];
                }
                if ($op === Myers::EQUAL) {
                    $this->assertSame($a[(int) $i], $b[(int) $j]);
                } else {
                    $edits++;
                }
            }
            $this->assertSame($a, $rebuiltA);
            $this->assertSame($b, $rebuiltB);
            $this->assertSame(count($a) + count($b) - 2 * self::lcs($a, $b), $edits, json_encode([$a, $b]) ?: '');
        }
    }

    public function test_past_the_edit_limit_the_middle_is_a_replacement(): void
    {
        $a = ['x', 'a', 'b', 'c', 'y'];
        $b = ['x', 'c', 'b', 'a', 'y'];

        $ops = (new Myers(1))->diff($a, $b);

        $this->assertSame([Myers::EQUAL, 0, 0], $ops[0]);
        $this->assertSame([Myers::EQUAL, 4, 4], $ops[count($ops) - 1]);
        $this->assertCount(2 + 3 + 3, $ops);
    }

    /** @return list<string> */
    private static function random(int $length): array
    {
        $out = [];
        for ($i = 0; $i < $length; $i++) {
            $out[] = ['a', 'b', 'c', 'd'][mt_rand(0, 3)];
        }

        return $out;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function lcs(array $a, array $b): int
    {
        $dp = array_fill(0, count($a) + 1, array_fill(0, count($b) + 1, 0));
        for ($i = 1; $i <= count($a); $i++) {
            for ($j = 1; $j <= count($b); $j++) {
                $dp[$i][$j] = $a[$i - 1] === $b[$j - 1] ? $dp[$i - 1][$j - 1] + 1 : max($dp[$i - 1][$j], $dp[$i][$j - 1]);
            }
        }

        return $dp[count($a)][count($b)];
    }
}
