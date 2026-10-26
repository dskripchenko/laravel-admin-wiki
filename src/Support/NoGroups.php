<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

use Dskripchenko\LaravelAdminWiki\Contracts\GroupResolver;
use Illuminate\Contracts\Auth\Authenticatable;

final class NoGroups implements GroupResolver
{
    public function groupsOf(Authenticatable $user): array
    {
        return [];
    }
}
