<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

enum ProposalStatus: string
{
    /** Waiting for an editor. */
    case Open = 'open';

    /** Published as a new version. */
    case Accepted = 'accepted';

    /** Declined by an editor. */
    case Rejected = 'rejected';

    /** Replaced by a newer proposal of the same author and source. */
    case Superseded = 'superseded';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::Open->value => 'Открыто',
            self::Accepted->value => 'Принято',
            self::Rejected->value => 'Отклонено',
            self::Superseded->value => 'Заменено',
        ];
    }
}
