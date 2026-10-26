<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Rendering;

/**
 * Small helpers for writing Markdown safely from data.
 */
final class Markdown
{
    /**
     * Makes data safe to drop into running Markdown text.
     *
     * The panel's renderer (@dskripchenko/ui) escapes HTML itself but knows
     * no backslash escapes, so a backslash would show up verbatim. Only what
     * would break the structure is changed: line breaks become spaces.
     */
    public static function escape(string $text): string
    {
        return trim((string) preg_replace('/\s*[\r\n]+\s*/', ' ', $text));
    }

    /**
     * A table cell: the renderer does understand `\|` there.
     */
    public static function cell(string $text): string
    {
        return str_replace('|', '\\|', self::escape($text));
    }

    /**
     * A link. Square brackets in the text would end it early, so they are
     * swapped for their full-width forms.
     */
    public static function link(string $text, string $url): string
    {
        $text = str_replace(['[', ']'], ['［', '］'], self::escape($text));

        return '['.($text === '' ? $url : $text).']('.str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $url).')';
    }

    /**
     * A warning callout for a block, plain emphasised text inline.
     */
    public static function warning(string $text, bool $block = true): string
    {
        return $block ? '> **Warning** '.self::escape($text) : '*'.self::escape($text).'*';
    }

    /**
     * A fenced block whose fence is longer than any backtick run inside.
     */
    public static function fence(string $language, string $body): string
    {
        preg_match_all('/`+/', $body, $runs);
        $longest = 0;
        foreach ($runs[0] as $run) {
            $longest = max($longest, strlen($run));
        }
        $fence = str_repeat('`', max(3, $longest + 1));

        return $fence.$language."\n".rtrim($body, "\n")."\n".$fence;
    }

    /**
     * The anchor id the panel's renderer gives a heading, mirroring the
     * slugger of @dskripchenko/ui. `$seen` carries the duplicate counters
     * across the headings of one document.
     *
     * @param  array<string, int>  $seen
     */
    public static function anchor(string $heading, array &$seen): string
    {
        $text = self::plain($heading);
        $base = mb_strtolower(trim($text));
        $base = (string) preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $base);
        $base = (string) preg_replace('/\s+/u', '-', $base);
        $base = (string) preg_replace('/-+/', '-', $base);
        $base = trim($base, '-');
        if ($base === '') {
            $base = 'section';
        }
        $count = $seen[$base] ?? 0;
        $seen[$base] = $count + 1;

        return $count === 0 ? $base : $base.'-'.$count;
    }

    /**
     * Heading text as the reader sees it: inline markup removed.
     */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace('/!?\[([^\]]*)\]\([^)]*\)/u', '$1', $text);
        $text = (string) preg_replace('/(?<![\p{L}\p{N}])[*_~]+|[*_~]+(?![\p{L}\p{N}])/u', '', $text);
        $text = str_replace(['`', '\\'], '', $text);

        return trim((string) preg_replace('/\s+#+\s*$/u', '', $text));
    }
}
