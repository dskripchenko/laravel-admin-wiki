<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

/**
 * How many reviewers must approve.
 */
enum ReviewRule: string
{
    case All = 'all';

    case Any = 'any';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::All->value => 'Все согласующие',
            self::Any->value => 'Любой из согласующих',
        ];
    }
}
