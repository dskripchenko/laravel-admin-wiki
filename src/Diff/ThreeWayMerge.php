<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Diff;

/**
 * A line-based diff3 merge.
 *
 * Both sides are matched against the base with Myers; lines matched in all
 * three are stable, and the stretches between them are taken from whichever
 * side changed them. A stretch changed differently on both sides is a
 * conflict, written with git-style markers.
 */
final class ThreeWayMerge
{
    private readonly Myers $myers;

    public function __construct(int $maxEdits = 2000)
    {
        $this->myers = new Myers($maxEdits);
    }

    public function merge(string $base, string $ours, string $theirs, string $oursLabel = 'ours', string $theirsLabel = 'theirs'): MergeResult
    {
        $o = self::split($base);
        $a = self::split($ours);
        $b = self::split($theirs);
        $toA = $this->matches($o, $a);
        $toB = $this->matches($o, $b);

        $out = [];
        $conflicts = [];
        $i = $ia = $ib = 0;
        $no = count($o);
        $na = count($a);
        $nb = count($b);
        while (true) {
            while ($i < $no && ($toA[$i] ?? null) === $ia && ($toB[$i] ?? null) === $ib) {
                $out[] = $o[$i];
                $i++;
                $ia++;
                $ib++;
            }
            if ($i >= $no && $ia >= $na && $ib >= $nb) {
                break;
            }

            $j = $i;
            while ($j < $no && ! (isset($toA[$j], $toB[$j]))) {
                $j++;
            }
            [$endA, $endB] = $j < $no ? [$toA[$j], $toB[$j]] : [$na, $nb];

            $chunkO = array_slice($o, $i, $j - $i);
            $chunkA = array_slice($a, $ia, $endA - $ia);
            $chunkB = array_slice($b, $ib, $endB - $ib);
            if ($chunkA === $chunkB || $chunkO === $chunkB) {
                array_push($out, ...$chunkA);
            } elseif ($chunkO === $chunkA) {
                array_push($out, ...$chunkB);
            } else {
                $conflicts[] = [
                    'base' => implode("\n", $chunkO),
                    'ours' => implode("\n", $chunkA),
                    'theirs' => implode("\n", $chunkB),
                ];
                array_push($out, '<<<<<<< '.$oursLabel, ...$chunkA);
                array_push($out, '=======', ...$chunkB);
                $out[] = '>>>>>>> '.$theirsLabel;
            }

            $i = $j;
            $ia = $endA;
            $ib = $endB;
        }

        return new MergeResult(implode("\n", $out), $conflicts);
    }

    /**
     * @param  list<string>  $base
     * @param  list<string>  $side
     * @return array<int, int> base index → side index of the equal lines
     */
    private function matches(array $base, array $side): array
    {
        $map = [];
        foreach ($this->myers->diff($base, $side) as [$op, $i, $j]) {
            if ($op === Myers::EQUAL) {
                $map[(int) $i] = (int) $j;
            }
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    private static function split(string $text): array
    {
        return explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    }
}
