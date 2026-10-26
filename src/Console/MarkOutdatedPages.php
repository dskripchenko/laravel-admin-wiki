<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Console;

use Dskripchenko\LaravelAdminWiki\Services\PageReviews;
use Illuminate\Console\Command;

/**
 * Marks outdated the published pages of spaces with a freshness period
 * that nobody published or confirmed within it. Schedule it daily; with
 * tenant schemas run it per tenant.
 */
final class MarkOutdatedPages extends Command
{
    protected $signature = 'wiki:mark-outdated';

    protected $description = 'Mark wiki pages outdated by the freshness period of their space';

    public function handle(PageReviews $reviews): int
    {
        $ids = $reviews->markOutdated();
        $this->info(sprintf('Pages marked outdated: %d', count($ids)));

        return self::SUCCESS;
    }
}
