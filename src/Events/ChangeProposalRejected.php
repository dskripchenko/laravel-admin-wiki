<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Events;

use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * An editor declined a change proposal; the note is on the proposal.
 */
final class ChangeProposalRejected implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly ChangeProposal $proposal,
        public readonly ?string $userId,
    ) {}
}
