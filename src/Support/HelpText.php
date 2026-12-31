<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;

/**
 * The short text of a help card: the first paragraph of a page as plain
 * text, without headings, code, tables, macros, images and markup.
 */
final class HelpText
{
    public static function firstParagraph(string $markdown, int $limit): string
    {
        $paragraph = [];
        $fence = null;

        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown)) as $line) {
            if ($fence !== null) {
                if (preg_match('/^ {0,3}'.preg_quote($fence, '/').'+\s*$/', $line) === 1) {
                    $fence = null;
                }

                continue;
            }
            if (preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $m) === 1) {
                $fence = $m[1];
                $text = self::finish($paragraph);
                if ($text !== '') {
                    return self::cut($text, $limit);
                }
                $paragraph = [];

                continue;
            }

            if (trim($line) === '' || self::isBlockStart($line)) {
                $text = self::finish($paragraph);
                if ($text !== '') {
                    return self::cut($text, $limit);
                }
                $paragraph = [];

                continue;
            }
            // The lines above were a heading, not a paragraph.
            if ($paragraph !== [] && preg_match('/^ {0,3}(=+|-+)\s*$/', $line) === 1) {
                $paragraph = [];

                continue;
            }
            // An indented block is code, unless it continues a paragraph.
            if ($paragraph === [] && preg_match('/^( {4}|\t)/', $line) === 1) {
                continue;
            }

            $paragraph[] = $line;
        }

        return self::cut(self::finish($paragraph), $limit);
    }

    /**
     * The whole page as plain text, one block (a paragraph, a heading, a list
     * item, a table row) to a line: no fenced code, comments, block macros,
     * rules, images, tags or markup. What a model is shown instead of the
     * page; the page itself never leaves.
     */
    public static function plain(string $markdown): string
    {
        $lines = [];
        $fence = null;
        $comment = false;

        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown)) as $line) {
            if ($fence !== null) {
                if (preg_match('/^ {0,3}'.preg_quote($fence, '/').'+\s*$/', $line) === 1) {
                    $fence = null;
                }

                continue;
            }
            if ($comment) {
                $comment = ! str_contains($line, '-->');

                continue;
            }
            if (preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $m) === 1) {
                $fence = $m[1];

                continue;
            }
            if (preg_match('/^\s*<!--/', $line) === 1) {
                $comment = ! str_contains($line, '-->');

                continue;
            }
            if (trim($line) === ''
                || preg_match('/^ {0,3}([-*_])(\s*\1){2,}\s*$/', $line) === 1
                || preg_match('/^ {0,3}=+\s*$/', $line) === 1
                || preg_match('/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/', $line) === 1
                || preg_match('/^\s*\{\{.*\}\}\s*$/u', $line) === 1) {
                continue;
            }

            $line = (string) preg_replace('/^ {0,3}#{1,6}\s+/', '', $line);
            if (preg_match('/^\s*\|/', $line) === 1) {
                $cells = array_filter(array_map('trim', explode('|', trim($line))), static fn (string $cell): bool => $cell !== '');
                $line = implode('; ', $cells);
            }

            $text = self::finish([$line]);
            if ($text !== '') {
                $lines[] = $text;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * A stretch of plain text of at most `$limit` characters that begins a
     * little before the character position `$at` (null: at the start of the
     * text), at the start of a word. An ellipsis marks each end that was cut.
     */
    public static function around(string $text, ?int $at, int $limit): string
    {
        $start = 0;
        if ($at !== null && $at > intdiv($limit, 4)) {
            $start = $at - intdiv($limit, 4);
            if (preg_match('/\s/u', mb_substr($text, $start - 1, 1)) !== 1) {
                $rest = (string) preg_replace('/^\S*\s*/u', '', mb_substr($text, $start), 1);
                $start = mb_strlen($text) - mb_strlen($rest);
            }
        }
        $tail = mb_substr($text, $start);

        return $start === 0 ? self::cut($tail, $limit) : '…'.self::cut($tail, $limit - 1);
    }

    /**
     * A line that is no part of a paragraph: a heading, a rule, a table row,
     * a block macro, a comment.
     */
    private static function isBlockStart(string $line): bool
    {
        return preg_match('/^ {0,3}#{1,6}(\s|$)/', $line) === 1
            || preg_match('/^ {0,3}([-*_])(\s*\1){2,}\s*$/', $line) === 1
            || preg_match('/^\s*\|/', $line) === 1
            || preg_match('/^\s*\{\{.*\}\}\s*$/u', $line) === 1
            || preg_match('/^\s*<!--/', $line) === 1;
    }

    /**
     * @param  list<string>  $lines
     */
    private static function finish(array $lines): string
    {
        $text = implode(' ', array_map(
            static fn (string $line): string => (string) preg_replace(
                ['/^\s*(>\s?)+/', '/^\s*(?:[-*+]|\d+[.)])\s+/', '/^\[[ xX]\]\s+/'],
                '',
                $line,
            ),
            $lines,
        ));

        // Entities go first so an escaped tag is removed like a real one.
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/\{\{.*?\}\}/u', '', $text);
        $text = (string) preg_replace('/!\[[^\]]*\](?:\([^)]*\)|\[[^\]]*\])/u', '', $text);
        $text = (string) preg_replace('/\[([^\]]+)\]\[[^\]]*\]/u', '$1', $text);
        $text = (string) preg_replace('/<\/?[A-Za-z][^>]*>/u', '', $text);
        $text = Markdown::plain($text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function cut(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        $head = mb_substr($text, 0, $limit - 1);
        $space = mb_strrpos($head, ' ');
        if ($space !== false && $space > $limit * 0.6) {
            $head = mb_substr($head, 0, $space);
        }

        return rtrim($head, ' ,;:.-').'…';
    }
}
