<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

final class ClosurePatternMacro implements PatternMacro
{
    /**
     * @param  \Closure(array<int|string, string>, RenderContext): string  $callback
     */
    public function __construct(private readonly string $pattern, private readonly \Closure $callback) {}

    public function pattern(): string
    {
        return $this->pattern;
    }

    public function replace(array $match, RenderContext $context): string
    {
        return ($this->callback)($match, $context);
    }
}
