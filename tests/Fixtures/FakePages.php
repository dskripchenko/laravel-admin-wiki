<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Fixtures;

use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Macros\PageLookup;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;

/**
 * In-memory pages for macro tests: no database involved.
 */
final class FakePages implements PageLookup
{
    /** @var array<string, Page> */
    private array $pages = [];

    /** @var array<int, string> */
    private array $bodies = [];

    /** @var array<int, list<Page>> */
    private array $children = [];

    public function add(string $spaceKey, string $slug, string $title, string $body, ?Page $parent = null, PageKind $kind = PageKind::Markdown): Page
    {
        $space = new Space(['key' => $spaceKey, 'name' => $spaceKey]);
        $space->id = crc32($spaceKey);
        $page = new Page(['slug' => $slug, 'title' => $title, 'kind' => $kind]);
        $page->id = count($this->pages) + 1;
        $page->space_id = $space->id;
        $page->setRelation('space', $space);
        $this->pages[$spaceKey.'/'.$slug] = $page;
        $this->bodies[$page->id] = $body;
        if ($parent !== null) {
            $this->children[$parent->id][] = $page;
        }

        return $page;
    }

    public function find(string $spaceKey, string $slug): ?Page
    {
        return $this->pages[$spaceKey.'/'.$slug] ?? null;
    }

    public function children(Page $page): array
    {
        return $this->children[$page->id] ?? [];
    }

    public function body(Page $page): string
    {
        return $this->bodies[$page->id] ?? '';
    }

    public function spaceKey(Page $page): string
    {
        return $page->space->key;
    }
}
