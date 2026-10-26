<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A change proposal was submitted. `$supersededIds` lists the open
 * proposals it replaced: those of the same page, source and author.
 */
final class ChangeProposalSubmitted implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $supersededIds
     */
    public function __construct(
        public readonly ChangeProposal $proposal,
        public readonly array $supersededIds,
    ) {}
}
