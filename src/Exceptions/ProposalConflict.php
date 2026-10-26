<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Exceptions;

use Dskripchenko\LaravelAdminWiki\Models\ChangeProposal;

/**
 * The page moved on since the proposal was written and the three-way merge
 * left conflicts. The proposal stays open; the merge attempt is in
 * `$conflict`.
 */
final class ProposalConflict extends WikiException
{
    public function __construct(
        public readonly ChangeProposal $proposal,
        public readonly EditConflict $conflict,
    ) {
        parent::__construct(
            'Предложение #:id расходится с текущей версией :number (конфликтов: :count). Попросите автора обновить предложение или перенесите правку вручную',
            ['id' => $proposal->id, 'number' => $conflict->current->number, 'count' => count($conflict->merge->conflicts)],
            $conflict,
        );
    }
}
