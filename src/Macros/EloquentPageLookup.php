<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;

class EloquentPageLookup implements PageLookup
{
    public function find(string $spaceKey, string $slug): ?Page
    {
        $space = Space::findByKey($spaceKey);
        if ($space === null) {
            return null;
        }
        /** @var Page|null $page */
        $page = $space->pages()->where('slug', $slug)->first();
        $page?->setRelation('space', $space);

        return $page;
    }

    public function children(Page $page): array
    {
        return array_values($page->children()->get()->all());
    }

    public function body(Page $page): string
    {
        return $page->body();
    }

    public function spaceKey(Page $page): string
    {
        return $page->space->key;
    }
}
