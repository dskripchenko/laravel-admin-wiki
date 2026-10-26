<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

final class ClosureMacro implements Macro
{
    /**
     * @param  \Closure(MacroCall, RenderContext): string  $callback
     */
    public function __construct(private readonly string $name, private readonly \Closure $callback) {}

    public function name(): string
    {
        return $this->name;
    }

    public function expand(MacroCall $call, RenderContext $context): string
    {
        return ($this->callback)($call, $context);
    }
}
