<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

final class MacroCall
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $argument,
        public readonly bool $block,
        public readonly string $raw,
        /** The whole Markdown document the call is in (for {{toc}}). */
        public readonly string $document,
        /** Lets a macro expand nested Markdown, as {{include}} does. */
        public readonly MacroExpander $expander,
    ) {}
}
