<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

/**
 * A named macro: `{{name}}` or `{{name:argument}}`. Alone on its line it is a
 * block call, otherwise an inline one. Returns Markdown that replaces the
 * call.
 */
interface Macro
{
    public function name(): string;

    public function expand(MacroCall $call, RenderContext $context): string;
}
