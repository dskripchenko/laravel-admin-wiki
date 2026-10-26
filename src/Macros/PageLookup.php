<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

use Dskripchenko\LaravelAdminWiki\Models\Page;

/**
 * What macros may read about other pages. The default reads the database;
 * tests and hosts may substitute it.
 */
interface PageLookup
{
    public function find(string $spaceKey, string $slug): ?Page;

    /**
     * @return list<Page>
     */
    public function children(Page $page): array;

    public function body(Page $page): string;

    public function spaceKey(Page $page): string;
}
