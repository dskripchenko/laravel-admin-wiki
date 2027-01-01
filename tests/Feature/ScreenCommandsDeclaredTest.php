<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdmin\Http\AdminApi;
use Dskripchenko\LaravelAdmin\Http\OpenApi\ScreenCommandSchema;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiDiffScreen;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiHomeScreen;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiPageScreen;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\WikiSpaceScreen;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Dskripchenko\LaravelApi\Services\Linter\LintIssue;
use Dskripchenko\LaravelApi\Services\Linter\OpenApiLinter;

/**
 * `runMethod` serves every screen, so the reference learns what a command
 * reads from the docblock of its method. Every command of the wiki has one.
 */
final class ScreenCommandsDeclaredTest extends TestCase
{
    public function test_every_command_of_a_screen_is_described(): void
    {
        foreach ([WikiPageScreen::class, WikiSpaceScreen::class, WikiHomeScreen::class, WikiDiffScreen::class] as $class) {
            $this->assertSame([], ScreenCommandSchema::undeclared($class), $class);
        }
    }

    public function test_the_reference_says_what_publishing_reads(): void
    {
        AdminApi::clearCache();
        $spec = json_decode(json_encode(AdminApi::getOpenApiConfig('admin'), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $content = $spec['paths']['/admin/'.WikiPageScreen::slug().'/runMethod']['post']['requestBody']['content'];
        $body = array_values($content)[0]['schema'];

        $this->assertContains('publish', $body['properties']['method']['enum']);
        $publish = collect($body['oneOf'])->firstWhere('title', 'publish');
        $this->assertSame(['page_id', 'body', 'edit_title', 'base_version_id', 'message'], array_keys($publish['properties']['payload']['properties']));
        $this->assertSame(['page_id', 'body'], $publish['properties']['payload']['required']);
    }

    public function test_the_linter_finds_nothing_to_say(): void
    {
        AdminApi::clearCache();

        $issues = (new OpenApiLinter)->lintVersionList(['admin' => AdminApi::class]);

        $this->assertSame([], array_map(
            static fn (LintIssue $i): string => "{$i->severity} {$i->rule} {$i->where}: {$i->message}",
            $issues,
        ));
    }
}
