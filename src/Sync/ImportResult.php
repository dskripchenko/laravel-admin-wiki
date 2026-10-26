<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Sync;

use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;

/**
 * What an import did, file by file (paths relative to the directory).
 */
final class ImportResult
{
    /**
     * @param  array<string, ChangeProposal>  $proposed  files that became change proposals
     * @param  list<string>  $unchanged  files that match their page (or the version they were exported from)
     * @param  list<string>  $unmatched  files with no page of their slug in the space
     * @param  array<string, string>  $failed  files refused, with the reason
     */
    public function __construct(
        public readonly array $proposed,
        public readonly array $unchanged,
        public readonly array $unmatched,
        public readonly array $failed,
    ) {}
}
