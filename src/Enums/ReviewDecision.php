<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

enum ReviewDecision: string
{
    case Pending = 'pending';

    case Approved = 'approved';

    case ChangesRequested = 'changes_requested';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::Pending->value => 'Ждёт решения',
            self::Approved->value => 'Согласовано',
            self::ChangesRequested->value => 'Нужны правки',
        ];
    }
}
