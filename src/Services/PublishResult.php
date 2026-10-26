<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Models\PageVersion;

final class PublishResult
{
    public function __construct(
        /** The current version after the call. */
        public readonly PageVersion $version,
        /** False when nothing changed and no version was written. */
        public readonly bool $created,
        /** True when the edit was based on an older version and merged cleanly. */
        public readonly bool $merged,
        /** True when the version waits for approval and the published one stays current. */
        public readonly bool $pending = false,
    ) {}
}
