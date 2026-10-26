<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

/**
 * A macro recognised by a regular expression in running text, such as issue
 * keys (`GAL-12`). It is never applied inside code, link targets or URLs.
 */
interface PatternMacro
{
    /**
     * A PCRE pattern with delimiters, e.g. `/\b[A-Z][A-Z0-9]+-\d+\b/`.
     */
    public function pattern(): string;

    /**
     * @param  array<int|string, string>  $match  the preg match of the pattern
     */
    public function replace(array $match, RenderContext $context): string;
}
