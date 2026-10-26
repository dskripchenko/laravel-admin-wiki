<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * An editor accepted a change proposal. `$version` is the version written
 * for it (on a page under review: the version waiting for approval), or
 * the current one when the page already had that text.
 */
final class ChangeProposalAccepted implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly ChangeProposal $proposal,
        public readonly PageVersion $version,
        public readonly ?string $userId,
    ) {}
}
