<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros\Builtin;

use Dskripchenko\LaravelAdminWiki\Macros\Macro;
use Dskripchenko\LaravelAdminWiki\Macros\MacroCall;
use Dskripchenko\LaravelAdminWiki\Macros\RenderContext;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;

/**
 * `{{toc}}` / `{{toc:4}}` — a list of the document's headings of levels 2 to
 * the given depth (3 by default), linked to the anchors the panel renders.
 */
final class TocMacro implements Macro
{
    public function name(): string
    {
        return 'toc';
    }

    public function expand(MacroCall $call, RenderContext $context): string
    {
        $depth = $call->argument !== null && ctype_digit(trim($call->argument)) ? (int) trim($call->argument) : 3;
        $depth = max(2, min(6, $depth));

        $seen = [];
        $items = [];
        $fence = null;
        foreach (explode("\n", $call->document) as $line) {
            if ($fence !== null) {
                if (preg_match('/^ {0,3}'.preg_quote($fence, '/').'+\s*$/', $line) === 1) {
                    $fence = null;
                }

                continue;
            }
            if (preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $m) === 1) {
                $fence = $m[1];

                continue;
            }
            if (preg_match('/^ {0,3}(#{1,6})\s+(.+?)\s*$/u', $line, $m) !== 1) {
                continue;
            }
            $level = strlen($m[1]);
            // Every heading takes part in de-duplication, listed or not.
            $anchor = Markdown::anchor($m[2], $seen);
            if ($level < 2 || $level > $depth) {
                continue;
            }
            $items[] = str_repeat('  ', $level - 2).'- '.Markdown::link(Markdown::plain($m[2]), '#'.$anchor);
        }

        return implode("\n", $items);
    }
}
