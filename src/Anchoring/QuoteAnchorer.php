<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Anchoring;

/**
 * Finds a quoted passage in a (changed) text — pure string work, no
 * database, no framework.
 *
 * 1. Every occurrence of the exact quote is a candidate. When there is none,
 *    the quote is tried again with its whitespace relaxed (a reflowed
 *    paragraph, a changed indent); when that fails too, the passage is gone
 *    and the anchor is orphaned.
 * 2. Candidates are ranked by how much of the remembered prefix ends right
 *    before them plus how much of the remembered suffix starts right after
 *    them; a tie goes to the one nearest the remembered start.
 *
 * Offsets are Unicode code points.
 */
final class QuoteAnchorer
{
    /** Code points of context kept on each side of a quote. */
    public const CONTEXT = 32;

    /** Occurrences considered at most; a quote this frequent is a poor anchor anyway. */
    private const MAX_CANDIDATES = 1000;

    public function __construct(private readonly int $context = self::CONTEXT) {}

    /**
     * The selector of the range [start, end) of the text.
     */
    public function describe(string $text, int $start, int $end): TextQuoteSelector
    {
        $length = mb_strlen($text);
        $start = max(0, min($start, $length));
        $end = max($start, min($end, $length));
        $from = max(0, $start - $this->context);

        return new TextQuoteSelector(
            mb_substr($text, $start, $end - $start),
            mb_substr($text, $from, $start - $from),
            mb_substr($text, $end, $this->context),
            $start,
        );
    }

    /**
     * A selector for a quote a user typed or picked: the occurrence that
     * best fits the given context, nearest to `$near`; null when the quote
     * is not in the text.
     */
    public function select(string $text, string $quote, ?int $near = null, string $prefix = '', string $suffix = ''): ?TextQuoteSelector
    {
        return $this->locate($text, new TextQuoteSelector($quote, $prefix, $suffix, $near))?->selector;
    }

    public function locate(string $text, TextQuoteSelector $selector): ?AnchorMatch
    {
        if (trim($selector->exact) === '' || $text === '') {
            return null;
        }
        $exact = true;
        $candidates = $this->exactCandidates($text, $selector->exact);
        if ($candidates === []) {
            $exact = false;
            $candidates = $this->relaxedCandidates($text, $selector->exact);
        }
        if ($candidates === []) {
            return null;
        }

        $prefixLength = strlen($selector->prefix);
        $suffixLength = strlen($selector->suffix);
        $best = null;
        $bestScore = -1;
        $bestDistance = PHP_INT_MAX;
        // Code point offsets are counted incrementally: candidates come in
        // text order, so the text is measured once overall.
        $bytePosition = 0;
        $charPosition = 0;
        foreach ($candidates as [$byteStart, $byteLength]) {
            $charPosition += mb_strlen(substr($text, $bytePosition, $byteStart - $bytePosition));
            $bytePosition = $byteStart;

            $before = substr($text, max(0, $byteStart - $prefixLength), min($byteStart, $prefixLength));
            $after = substr($text, $byteStart + $byteLength, $suffixLength);
            $score = self::commonSuffix($before, $selector->prefix) + self::commonPrefix($after, $selector->suffix);
            $distance = $selector->start === null ? 0 : abs($charPosition - $selector->start);
            if ($score > $bestScore || ($score === $bestScore && $distance < $bestDistance)) {
                $best = [$byteStart, $byteLength, $charPosition];
                $bestScore = $score;
                $bestDistance = $distance;
            }
        }
        if ($best === null) {
            return null;
        }

        [$byteStart, $byteLength, $start] = $best;
        $quote = substr($text, $byteStart, $byteLength);
        $end = $start + mb_strlen($quote);

        return new AnchorMatch($start, $end, $quote, $exact, count($candidates), $this->describe($text, $start, $end));
    }

    /**
     * Byte offsets and lengths of every occurrence, overlapping ones
     * included.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function exactCandidates(string $text, string $quote): array
    {
        $out = [];
        $length = strlen($quote);
        $offset = 0;
        while (count($out) < self::MAX_CANDIDATES && ($position = strpos($text, $quote, $offset)) !== false) {
            $out[] = [$position, $length];
            // Step over one whole character, so offsets stay on character boundaries.
            $offset = $position + max(1, strlen(mb_substr(substr($text, $position, 4), 0, 1)));
        }

        return $out;
    }

    /**
     * Occurrences with any run of whitespace in the quote matching any run
     * of whitespace in the text.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function relaxedCandidates(string $text, string $quote): array
    {
        $words = preg_split('/\s+/u', trim($quote), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false || $words === []) {
            return [];
        }
        $pattern = '/'.implode('\s+', array_map(static fn (string $word): string => preg_quote($word, '/'), $words)).'/u';
        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
            return [];
        }
        $out = [];
        foreach (array_slice($matches[0], 0, self::MAX_CANDIDATES) as [$found, $offset]) {
            $out[] = [$offset, strlen($found)];
        }

        return $out;
    }

    /**
     * Bytes shared at the end of both strings.
     */
    private static function commonSuffix(string $a, string $b): int
    {
        $n = 0;
        $la = strlen($a);
        $lb = strlen($b);
        while ($n < $la && $n < $lb && $a[$la - 1 - $n] === $b[$lb - 1 - $n]) {
            $n++;
        }

        return $n;
    }

    /**
     * Bytes shared at the start of both strings.
     */
    private static function commonPrefix(string $a, string $b): int
    {
        $n = 0;
        $limit = min(strlen($a), strlen($b));
        while ($n < $limit && $a[$n] === $b[$n]) {
            $n++;
        }

        return $n;
    }
}
