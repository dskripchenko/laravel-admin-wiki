<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Diff;

/**
 * Line diff with word-level refinement of changed lines.
 */
final class Differ
{
    private readonly Myers $myers;

    public function __construct(private readonly int $context = 3, int $maxEdits = 2000)
    {
        $this->myers = new Myers($maxEdits);
    }

    public function diff(string $old, string $new): DiffResult
    {
        $a = self::lines($old);
        $b = self::lines($new);

        /** @var list<DiffLine> $entries */
        $entries = [];
        $removed = [];
        $added = [];
        $flush = function () use (&$entries, &$removed, &$added): void {
            foreach ($this->refine($removed, $added) as $line) {
                $entries[] = $line;
            }
            $removed = [];
            $added = [];
        };
        foreach ($this->myers->diff($a, $b) as [$op, $i, $j]) {
            if ($op === Myers::EQUAL) {
                $flush();
                $entries[] = new DiffLine(DiffLine::CONTEXT, (int) $i + 1, (int) $j + 1, $a[(int) $i]);
            } elseif ($op === Myers::DELETE) {
                $removed[] = new DiffLine(DiffLine::REMOVE, (int) $i + 1, null, $a[(int) $i]);
            } else {
                $added[] = new DiffLine(DiffLine::ADD, null, (int) $j + 1, $b[(int) $j]);
            }
        }
        $flush();

        $countAdded = 0;
        $countRemoved = 0;
        foreach ($entries as $entry) {
            $countAdded += $entry->type === DiffLine::ADD ? 1 : 0;
            $countRemoved += $entry->type === DiffLine::REMOVE ? 1 : 0;
        }

        return new DiffResult($this->hunks($entries), $countAdded, $countRemoved);
    }

    /**
     * Word segments of two strings: what one line kept, dropped and gained.
     *
     * @return array{old: list<array{type: 'equal'|'add'|'remove', text: string}>, new: list<array{type: 'equal'|'add'|'remove', text: string}>}
     */
    public function words(string $old, string $new): array
    {
        $a = self::tokens($old);
        $b = self::tokens($new);
        $oldSegments = [];
        $newSegments = [];
        foreach ($this->myers->diff($a, $b) as [$op, $i, $j]) {
            if ($op === Myers::EQUAL) {
                self::push($oldSegments, 'equal', $a[(int) $i]);
                self::push($newSegments, 'equal', $b[(int) $j]);
            } elseif ($op === Myers::DELETE) {
                self::push($oldSegments, 'remove', $a[(int) $i]);
            } else {
                self::push($newSegments, 'add', $b[(int) $j]);
            }
        }

        return ['old' => $oldSegments, 'new' => $newSegments];
    }

    /**
     * Lines of a text; CRLF is normalised and a final newline does not make
     * an extra empty line.
     *
     * @return list<string>
     */
    public static function lines(string $text): array
    {
        if ($text === '') {
            return [];
        }
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        if (end($lines) === '') {
            array_pop($lines);
        }

        return $lines;
    }

    /**
     * Runs of whitespace, of word characters, and single other characters.
     *
     * @return list<string>
     */
    private static function tokens(string $text): array
    {
        preg_match_all('/\s+|[\p{L}\p{N}_]+|./us', $text, $matches);

        return $matches[0];
    }

    /**
     * @param  list<array{type: 'equal'|'add'|'remove', text: string}>  $segments
     * @param  'equal'|'add'|'remove'  $type
     */
    private static function push(array &$segments, string $type, string $text): void
    {
        $last = count($segments) - 1;
        if ($last >= 0 && $segments[$last]['type'] === $type) {
            $segments[$last]['text'] .= $text;

            return;
        }
        $segments[] = ['type' => $type, 'text' => $text];
    }

    /**
     * A change block, removed lines first, with the n-th removed line paired
     * with the n-th added one for word segments.
     *
     * @param  list<DiffLine>  $removed
     * @param  list<DiffLine>  $added
     * @return list<DiffLine>
     */
    private function refine(array $removed, array $added): array
    {
        $pairs = min(count($removed), count($added));
        for ($p = 0; $p < $pairs; $p++) {
            $words = $this->words($removed[$p]->text, $added[$p]->text);
            $removed[$p] = $removed[$p]->withSegments($words['old']);
            $added[$p] = $added[$p]->withSegments($words['new']);
        }

        return [...$removed, ...$added];
    }

    /**
     * @param  list<DiffLine>  $entries
     * @return list<Hunk>
     */
    private function hunks(array $entries): array
    {
        $ranges = [];
        foreach ($entries as $index => $entry) {
            if ($entry->type === DiffLine::CONTEXT) {
                continue;
            }
            $from = max(0, $index - $this->context);
            $to = min(count($entries) - 1, $index + $this->context);
            $last = count($ranges) - 1;
            if ($last >= 0 && $from <= $ranges[$last][1] + 1) {
                // The whole element at once: assigning to its second key alone makes the
                // first one optional for newer PHPStan, which then rejects the destructuring below.
                $ranges[$last] = [$ranges[$last][0], max($ranges[$last][1], $to)];
            } else {
                $ranges[] = [$from, $to];
            }
        }

        // Lines of each side before every entry, for the hunk headers.
        $oldBefore = [];
        $newBefore = [];
        $old = 0;
        $new = 0;
        foreach ($entries as $index => $entry) {
            $oldBefore[$index] = $old;
            $newBefore[$index] = $new;
            $old += $entry->oldNumber !== null ? 1 : 0;
            $new += $entry->newNumber !== null ? 1 : 0;
        }

        $hunks = [];
        foreach ($ranges as [$from, $to]) {
            $lines = array_slice($entries, $from, $to - $from + 1);
            $oldCount = count(array_filter($lines, static fn (DiffLine $l): bool => $l->oldNumber !== null));
            $newCount = count(array_filter($lines, static fn (DiffLine $l): bool => $l->newNumber !== null));
            $hunks[] = new Hunk(
                $oldBefore[$from] + ($oldCount > 0 ? 1 : 0),
                $oldCount,
                $newBefore[$from] + ($newCount > 0 ? 1 : 0),
                $newCount,
                $lines,
            );
        }

        return $hunks;
    }
}
