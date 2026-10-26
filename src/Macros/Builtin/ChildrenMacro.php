<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros\Builtin;

use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Macros\Macro;
use Dskripchenko\LaravelAdminWiki\Macros\MacroCall;
use Dskripchenko\LaravelAdminWiki\Macros\RenderContext;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;

/**
 * `{{children}}` — links to the child pages of the current page;
 * `{{children:SPACE/slug}}` — of another page.
 */
final class ChildrenMacro implements Macro
{
    public function name(): string
    {
        return 'children';
    }

    public function expand(MacroCall $call, RenderContext $context): string
    {
        $page = $call->argument === null ? $context->page : $context->resolve($call->argument);
        if ($page === null || ($call->argument !== null && ! $context->canView($page))) {
            throw new WikiException('Страница :ref не найдена', ['ref' => (string) $call->argument]);
        }

        $items = [];
        foreach ($context->pages->children($page) as $child) {
            // A child under a view restriction stays out of the list.
            if (! $context->canView($child)) {
                continue;
            }
            $items[] = '- '.Markdown::link($child->title, $context->urlOf($child));
        }

        return $items === [] ? '' : implode("\n", $items);
    }
}
