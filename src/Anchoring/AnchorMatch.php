<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Anchoring;

/**
 * Where a selector was found in a text.
 */
final class AnchorMatch
{
    public function __construct(
        /** Code point offsets of the quote in the text, end exclusive. */
        public readonly int $start,
        public readonly int $end,
        /** The quote as it stands in the text (differs from the selector's in whitespace when `$exact` is false). */
        public readonly string $quote,
        /** False when the quote was found only with its whitespace relaxed. */
        public readonly bool $exact,
        /** How many places the quote occurs at; above one the context decided. */
        public readonly int $candidates,
        /** The selector refreshed for this text: new context and start. */
        public readonly TextQuoteSelector $selector,
    ) {}
}
