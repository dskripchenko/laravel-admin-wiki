<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

/**
 * Where a change proposal came from.
 */
enum ProposalSource: string
{
    /** A reader suggested an edit in the panel. */
    case User = 'user';

    /** A language model suggested bringing the page up to date. */
    case Llm = 'llm';

    /** A file changed in a git repository bound to the page. */
    case Git = 'git';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::User->value => 'Читатель',
            self::Llm->value => 'Языковая модель',
            self::Git->value => 'Git',
        ];
    }
}
