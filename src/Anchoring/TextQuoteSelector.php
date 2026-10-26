<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Anchoring;

/**
 * Where a comment points in a text, in the manner of the W3C Web
 * Annotation TextQuoteSelector: the exact quote, a little text before and
 * after it to tell repeated quotes apart, plus a TextPositionSelector-like
 * hint of where it started.
 *
 * Positions count Unicode code points (not bytes, not UTF-16 units) of the
 * page's Markdown source.
 */
final class TextQuoteSelector
{
    public function __construct(
        public readonly string $exact,
        public readonly string $prefix = '',
        public readonly string $suffix = '',
        /** The start of the quote when it was last found; a tie-breaker, never trusted alone. */
        public readonly ?int $start = null,
    ) {}

    public function end(): ?int
    {
        return $this->start === null ? null : $this->start + mb_strlen($this->exact);
    }

    /**
     * @return array{type: string, exact: string, prefix: string, suffix: string, start: int|null}
     */
    public function toArray(): array
    {
        return [
            'type' => 'TextQuoteSelector',
            'exact' => $this->exact,
            'prefix' => $this->prefix,
            'suffix' => $this->suffix,
            'start' => $this->start,
        ];
    }
}
