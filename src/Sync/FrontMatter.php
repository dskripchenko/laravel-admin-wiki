<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Sync;

/**
 * YAML front matter of exported pages — the small subset the pack writes
 * and reads, with no YAML library:
 *
 *     ---
 *     title: "Getting started"
 *     slug: getting-started
 *     labels: ["guide", "api"]
 *     position: 2
 *     ---
 *     <the page body, byte for byte>
 *
 * Reading also accepts what people write by hand: bare and single-quoted
 * scalars, block lists (`- item`), comments and blank lines. Anything else
 * (nested maps, multi-line scalars) is outside the subset and is read as a
 * plain string or skipped.
 */
final class FrontMatter
{
    /**
     * @param  array<string, string|int|list<string>>  $meta
     */
    public static function compose(array $meta, string $body): string
    {
        $lines = ['---'];
        foreach ($meta as $key => $value) {
            $lines[] = $key.': '.match (true) {
                is_int($value) => (string) $value,
                is_array($value) => '['.implode(', ', array_map(self::quote(...), $value)).']',
                default => self::quote($value),
            };
        }
        $lines[] = '---';

        return implode("\n", $lines)."\n".$body;
    }

    /**
     * The front matter and the body. Text without front matter is all body.
     *
     * @return array{0: array<string, string|list<string>>, 1: string}
     */
    public static function split(string $text): array
    {
        if (preg_match('/\A---[ \t]*\r?\n/', $text, $open) !== 1) {
            return [[], $text];
        }
        if (preg_match('/^---[ \t]*(?:\r?\n|\z)/m', $text, $close, PREG_OFFSET_CAPTURE, strlen($open[0])) !== 1) {
            return [[], $text];
        }
        $header = substr($text, strlen($open[0]), $close[0][1] - strlen($open[0]));
        $body = substr($text, $close[0][1] + strlen($close[0][0]));

        return [self::parse($header), $body];
    }

    /**
     * @return array<string, string|list<string>>
     */
    private static function parse(string $header): array
    {
        $meta = [];
        $listKey = null;
        foreach (preg_split('/\r?\n/', $header) ?: [] as $line) {
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            if ($listKey !== null && preg_match('/^\s+-\s*(.*)$/', $line, $item) === 1) {
                $list = $meta[$listKey];
                $meta[$listKey] = [...(is_array($list) ? $list : []), self::scalar($item[1])];

                continue;
            }
            $listKey = null;
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_-]*)\s*:\s*(.*)$/', $line, $pair) !== 1) {
                continue;
            }
            [, $key, $value] = $pair;
            $value = trim($value);
            if ($value === '') {
                $meta[$key] = [];
                $listKey = $key;
            } elseif (str_starts_with($value, '[') && str_ends_with($value, ']')) {
                $meta[$key] = self::flowList(substr($value, 1, -1));
            } else {
                $meta[$key] = self::scalar($value);
            }
        }

        return $meta;
    }

    /**
     * @return list<string>
     */
    private static function flowList(string $inner): array
    {
        preg_match_all('/\s*("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\']|\'\')*\'|[^,]+)\s*(?:,|$)/', $inner, $matches);
        $out = [];
        foreach ($matches[1] as $item) {
            $item = self::scalar($item);
            if ($item !== '') {
                $out[] = $item;
            }
        }

        return $out;
    }

    private static function scalar(string $value): string
    {
        $value = trim($value);
        if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
            $decoded = json_decode($value);

            return is_string($decoded) ? $decoded : substr($value, 1, -1);
        }
        if (strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
            return str_replace("''", "'", substr($value, 1, -1));
        }

        // A trailing comment on a bare scalar.
        return trim((string) preg_replace('/\s+#.*$/', '', $value));
    }

    private static function quote(string $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
