<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

use Dskripchenko\LaravelAdminWiki\Access\PageAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\PageUrlGenerator;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Everything a macro may depend on, passed explicitly so expansion stays a
 * function of its inputs.
 */
final class RenderContext
{
    /**
     * @param  list<int>  $stack  ids of the pages being rendered, outermost first
     */
    public function __construct(
        public readonly ?Page $page,
        public readonly ?Authenticatable $user,
        public readonly PageLookup $pages,
        public readonly PageUrlGenerator $urls,
        public readonly WikiAccess $access,
        public readonly int $maxDepth = 3,
        public readonly array $stack = [],
        /** The page-level access path; without it only the space is checked. */
        public readonly ?PageAccess $pageAccess = null,
    ) {}

    public function depth(): int
    {
        return max(0, count($this->stack) - 1);
    }

    /**
     * The context for a page included into the current one.
     */
    public function nested(Page $page): self
    {
        return new self($page, $this->user, $this->pages, $this->urls, $this->access, $this->maxDepth, [...$this->stack, $page->id], $this->pageAccess);
    }

    public function isRendering(Page $page): bool
    {
        return in_array($page->id, $this->stack, true);
    }

    public function canView(Page $page): bool
    {
        return $this->pageAccess !== null
            ? $this->pageAccess->canView($this->user, $page)
            : $this->access->canView($this->user, $page->space);
    }

    public function urlOf(Page $page): string
    {
        return $this->urls->page($this->pages->spaceKey($page), $page->slug);
    }

    /**
     * Resolves `SPACE/slug`, or a bare `slug` in the current page's space.
     */
    public function resolve(string $reference): ?Page
    {
        $reference = trim($reference);
        if (str_contains($reference, '/')) {
            [$space, $slug] = explode('/', $reference, 2);
        } else {
            if ($this->page === null) {
                return null;
            }
            [$space, $slug] = [$this->pages->spaceKey($this->page), $reference];
        }
        if (trim($space) === '' || trim($slug) === '') {
            return null;
        }

        return $this->pages->find(trim($space), trim($slug));
    }
}
