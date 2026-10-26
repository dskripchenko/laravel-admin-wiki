<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

enum SpaceType: string
{
    case Project = 'project';
    case Team = 'team';
    case Personal = 'personal';
    case Global = 'global';

    /**
     * Captions for selects; source strings, translated per request.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Project->value => 'Проект',
            self::Team->value => 'Команда',
            self::Personal->value => 'Личное',
            self::Global->value => 'Общее',
        ];
    }
}
