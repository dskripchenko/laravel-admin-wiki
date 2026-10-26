<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Diff;

/**
 * Myers' O((N+M)D) shortest edit script over two sequences of strings.
 *
 * The trace keeps, for every edit distance d, only the d+1 furthest-reaching
 * x values of that round as a packed list, so memory grows as D²/2 integers.
 * Past `$maxEdits` the remaining middle part is reported as a whole
 * replacement: a correct but coarser script, instead of unbounded memory.
 */
final class Myers
{
    public const EQUAL = '=';

    public const DELETE = '-';

    public const INSERT = '+';

    public function __construct(private readonly int $maxEdits = 2000) {}

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{0: '='|'-'|'+', 1: int|null, 2: int|null}> op, index in $a, index in $b
     */
    public function diff(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);

        $start = 0;
        while ($start < $n && $start < $m && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = $n;
        $endB = $m;
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $endA--;
            $endB--;
        }

        $ops = [];
        for ($i = 0; $i < $start; $i++) {
            $ops[] = [self::EQUAL, $i, $i];
        }
        foreach ($this->middle($a, $b, $start, $endA, $start, $endB) as $op) {
            $ops[] = $op;
        }
        for ($i = $endA, $j = $endB; $i < $n; $i++, $j++) {
            $ops[] = [self::EQUAL, $i, $j];
        }

        return $ops;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{0: '='|'-'|'+', 1: int|null, 2: int|null}>
     */
    private function middle(array $a, array $b, int $a0, int $a1, int $b0, int $b1): array
    {
        $n = $a1 - $a0;
        $m = $b1 - $b0;
        if ($n === 0 || $m === 0) {
            return $this->replacement($a0, $a1, $b0, $b1);
        }

        $limit = min($n + $m, max(1, $this->maxEdits));
        /** @var list<list<int>> $trace */
        $trace = [];
        for ($d = 0; $d <= $limit; $d++) {
            $prev = $d > 0 ? $trace[$d - 1] : [];
            $round = [];
            for ($k = -$d; $k <= $d; $k += 2) {
                if ($d === 0) {
                    $x = 0;
                } elseif ($k === -$d || ($k !== $d && $prev[($k + $d - 2) >> 1] < $prev[($k + $d) >> 1])) {
                    $x = $prev[($k + $d) >> 1];
                } else {
                    $x = $prev[($k + $d - 2) >> 1] + 1;
                }
                $y = $x - $k;
                while ($x < $n && $y < $m && $a[$a0 + $x] === $b[$b0 + $y]) {
                    $x++;
                    $y++;
                }
                $round[] = $x;
                if ($x >= $n && $y >= $m) {
                    $trace[] = $round;

                    return $this->backtrack($trace, $n, $m, $a0, $b0);
                }
            }
            $trace[] = $round;
        }

        return $this->replacement($a0, $a1, $b0, $b1);
    }

    /**
     * @param  list<list<int>>  $trace
     * @return list<array{0: '='|'-'|'+', 1: int|null, 2: int|null}>
     */
    private function backtrack(array $trace, int $n, int $m, int $a0, int $b0): array
    {
        $ops = [];
        $x = $n;
        $y = $m;
        for ($d = count($trace) - 1; $d > 0; $d--) {
            $prev = $trace[$d - 1];
            $k = $x - $y;
            $down = $k === -$d || ($k !== $d && $prev[($k + $d - 2) >> 1] < $prev[($k + $d) >> 1]);
            $prevK = $down ? $k + 1 : $k - 1;
            $prevX = $prev[($prevK + $d - 1) >> 1];
            $prevY = $prevX - $prevK;
            while ($x > $prevX && $y > $prevY) {
                $ops[] = [self::EQUAL, $a0 + $x - 1, $b0 + $y - 1];
                $x--;
                $y--;
            }
            $ops[] = $down ? [self::INSERT, null, $b0 + $y - 1] : [self::DELETE, $a0 + $x - 1, null];
            $x = $prevX;
            $y = $prevY;
        }
        while ($x > 0 && $y > 0) {
            $ops[] = [self::EQUAL, $a0 + $x - 1, $b0 + $y - 1];
            $x--;
            $y--;
        }

        return array_reverse($ops);
    }

    /**
     * @return list<array{0: '='|'-'|'+', 1: int|null, 2: int|null}>
     */
    private function replacement(int $a0, int $a1, int $b0, int $b1): array
    {
        $ops = [];
        for ($i = $a0; $i < $a1; $i++) {
            $ops[] = [self::DELETE, $i, null];
        }
        for ($j = $b0; $j < $b1; $j++) {
            $ops[] = [self::INSERT, null, $j];
        }

        return $ops;
    }
}
