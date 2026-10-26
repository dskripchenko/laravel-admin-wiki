<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

enum PageKind: string
{
    /** Markdown text, rendered by the panel's Markdown renderer. */
    case Markdown = 'markdown';

    /** An OpenAPI (or Swagger) document in YAML or JSON. */
    case OpenApi = 'openapi';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::Markdown->value => 'Markdown',
            self::OpenApi->value => 'OpenAPI',
        ];
    }
}
