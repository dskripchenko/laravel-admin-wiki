<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Rendering;

use Dskripchenko\LaravelAdminWiki\Access\PageAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\PageUrlGenerator;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Macros\MacroExpander;
use Dskripchenko\LaravelAdminWiki\Macros\PageLookup;
use Dskripchenko\LaravelAdminWiki\Macros\RenderContext;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Page body → Markdown for the panel's Markdown renderer.
 *
 * A Markdown page has its macros expanded; an OpenAPI page becomes a single
 * ```openapi block, which the panel draws as API widgets.
 */
class PageRenderer
{
    public function __construct(
        private readonly MacroExpander $expander,
        private readonly PageLookup $pages,
        private readonly PageUrlGenerator $urls,
        private readonly WikiAccess $access,
        private readonly int $includeDepth = 3,
        private readonly ?PageAccess $pageAccess = null,
    ) {}

    public function context(?Page $page, ?Authenticatable $user): RenderContext
    {
        return new RenderContext($page, $user, $this->pages, $this->urls, $this->access, $this->includeDepth, $page === null ? [] : [$page->id], $this->pageAccess);
    }

    /**
     * @param  string|null  $body  a body to render instead of the current one (a version, a draft)
     */
    public function render(Page $page, ?Authenticatable $user, ?string $body = null): string
    {
        $body ??= $page->body();

        return $this->renderBody($page->kind, $body, $this->context($page, $user));
    }

    public function renderBody(PageKind $kind, string $body, RenderContext $context): string
    {
        if ($kind === PageKind::OpenApi) {
            return Markdown::fence('openapi', $body);
        }

        return $this->expander->expand($body, $context);
    }
}
