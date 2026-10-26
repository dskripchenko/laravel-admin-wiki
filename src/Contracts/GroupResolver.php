<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The groups a user belongs to, for page restrictions naming
 * `group:<name>` subjects. The names are the host's: roles, teams,
 * project roles — whatever it lets editors type.
 *
 * The default knows no groups: restrictions then name users only.
 */
interface GroupResolver
{
    /**
     * @return list<string> group names, without the `group:` prefix
     */
    public function groupsOf(Authenticatable $user): array;
}
