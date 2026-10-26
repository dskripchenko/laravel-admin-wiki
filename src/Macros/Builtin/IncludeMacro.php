<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros\Builtin;

use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Macros\Macro;
use Dskripchenko\LaravelAdminWiki\Macros\MacroCall;
use Dskripchenko\LaravelAdminWiki\Macros\RenderContext;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;

/**
 * `{{include:SPACE/slug}}` — the current body of another page, with its own
 * macros expanded. Refuses pages the reader may not see (without telling
 * them apart from missing ones), cycles, and nesting past the configured
 * depth.
 */
final class IncludeMacro implements Macro
{
    public function name(): string
    {
        return 'include';
    }

    public function expand(MacroCall $call, RenderContext $context): string
    {
        $reference = trim((string) $call->argument);
        if ($reference === '') {
            throw new WikiException('Укажите страницу: {{include:SPACE/slug}}');
        }
        $page = $context->resolve($reference);
        if ($page === null || ! $context->canView($page)) {
            throw new WikiException('Страница :ref не найдена', ['ref' => $reference]);
        }
        if ($context->isRendering($page)) {
            throw new WikiException('Страница :ref включает саму себя', ['ref' => $reference]);
        }
        if ($context->depth() >= $context->maxDepth) {
            throw new WikiException('Слишком глубокое включение страниц: :ref', ['ref' => $reference]);
        }

        $body = $context->pages->body($page);
        if ($page->kind === PageKind::OpenApi) {
            return Markdown::fence('openapi', $body);
        }

        return $call->expander->expand($body, $context->nested($page));
    }
}
