<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

use Dskripchenko\LaravelAdminWiki\Macros\Builtin\ChildrenMacro;
use Dskripchenko\LaravelAdminWiki\Macros\Builtin\IncludeMacro;
use Dskripchenko\LaravelAdminWiki\Macros\Builtin\TocMacro;

/**
 * The macros known to the renderer. A container singleton: it holds code,
 * not data, so it is safe to share between requests and tenants. Register
 * macros in a service provider's boot(), not per request.
 */
final class MacroRegistry
{
    /** @var array<string, Macro> */
    private array $macros = [];

    /** @var array<string, PatternMacro> */
    private array $patterns = [];

    public static function withBuiltins(): self
    {
        return (new self)
            ->register(new TocMacro)
            ->register(new ChildrenMacro)
            ->register(new IncludeMacro);
    }

    public function register(Macro $macro): self
    {
        $name = strtolower($macro->name());
        if (preg_match('/^[a-z][a-z0-9_.-]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("Invalid macro name `{$macro->name()}`");
        }
        $this->macros[$name] = $macro;

        return $this;
    }

    /**
     * @param  \Closure(MacroCall, RenderContext): string  $callback
     */
    public function macro(string $name, \Closure $callback): self
    {
        return $this->register(new ClosureMacro($name, $callback));
    }

    /**
     * Registers a pattern macro; a later registration with the same pattern
     * replaces the earlier one.
     */
    public function pattern(PatternMacro $macro): self
    {
        if (@preg_match($macro->pattern(), '') === false) {
            throw new \InvalidArgumentException("Invalid macro pattern `{$macro->pattern()}`");
        }
        $this->patterns[$macro->pattern()] = $macro;

        return $this;
    }

    /**
     * @param  \Closure(array<int|string, string>, RenderContext): string  $callback
     */
    public function patternUsing(string $pattern, \Closure $callback): self
    {
        return $this->pattern(new ClosurePatternMacro($pattern, $callback));
    }

    public function forget(string $name): self
    {
        unset($this->macros[strtolower($name)]);

        return $this;
    }

    public function get(string $name): ?Macro
    {
        return $this->macros[strtolower($name)] ?? null;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->macros);
    }

    /** @return list<PatternMacro> */
    public function patterns(): array
    {
        return array_values($this->patterns);
    }
}
