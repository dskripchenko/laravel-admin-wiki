<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Contracts;

/**
 * Where links to wiki pages lead. Macros ({{children}}, breadcrumbs, the
 * host's own) use it, so a host rendering pages outside the panel can point
 * them elsewhere.
 */
interface PageUrlGenerator
{
    public function page(string $spaceKey, string $slug): string;

    public function space(string $spaceKey): string;

    public function diff(string $spaceKey, string $slug, int $from, int $to): string;
}
