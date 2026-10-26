<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Contracts;

/**
 * Display names of users by their ids, for authors and owners.
 */
interface UserDirectory
{
    /**
     * @param  list<string>  $ids
     * @return array<string, string> id → name; unknown ids are left out
     */
    public function names(array $ids): array;
}
