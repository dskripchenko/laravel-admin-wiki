<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Content\ContentValidator;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Exceptions\InvalidContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContentValidatorTest extends TestCase
{
    /** @return iterable<string, array{string, bool, bool}> */
    public static function specs(): iterable
    {
        yield 'json openapi' => ['{"openapi": "3.1.0", "info": {}}', true, true];
        yield 'json swagger' => ['{"swagger": "2.0"}', true, true];
        yield 'json without key' => ['{"info": {}}', false, true];
        yield 'json list' => ['[1, 2]', false, true];
        yield 'broken json' => ['{"openapi": ', false, true];
        yield 'yaml' => ["openapi: 3.0.3\ninfo:\n  title: T\n", true, true];
        yield 'yaml without key' => ["info:\n  title: T\n", false, true];
        yield 'broken yaml' => ["openapi: 3.0.3\ninfo: [\n", false, true];
        yield 'yaml, structural check' => ["openapi: '3.0.3'\ninfo:\n  title: T\n", true, false];
        yield 'yaml with tabs, structural check' => ["openapi: 3.0.3\ninfo:\n\ttitle: T\n", false, false];
        yield 'yaml without key, structural check' => ["info:\n  openapi: 3\n", false, false];
        yield 'empty' => ['  ', false, true];
    }

    #[DataProvider('specs')]
    public function test_openapi_bodies_are_checked(string $body, bool $valid, bool $symfony): void
    {
        $validator = new ContentValidator(useSymfonyYaml: $symfony);
        if (! $valid) {
            $this->expectException(InvalidContent::class);
        }

        $validator->validate(PageKind::OpenApi, $body);

        $this->addToAssertionCount(1);
    }

    public function test_markdown_is_limited_by_size_and_encoding(): void
    {
        $validator = new ContentValidator(maxBody: 10);
        $validator->validate(PageKind::Markdown, '# ok');

        try {
            $validator->validate(PageKind::Markdown, str_repeat('x', 11));
            $this->fail('too long');
        } catch (InvalidContent) {
        }
        $this->expectException(InvalidContent::class);
        $validator->validate(PageKind::Markdown, "\xff\xfe");
    }
}
