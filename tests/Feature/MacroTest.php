<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Access\PermissiveAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Macros\MacroCall;
use Dskripchenko\LaravelAdminWiki\Macros\MacroExpander;
use Dskripchenko\LaravelAdminWiki\Macros\MacroRegistry;
use Dskripchenko\LaravelAdminWiki\Macros\RenderContext;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Support\PanelUrls;
use Dskripchenko\LaravelAdminWiki\Tests\Fixtures\FakePages;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Expansion runs against in-memory pages: it touches no database.
 */
final class MacroTest extends TestCase
{
    private FakePages $pages;

    private MacroRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pages = new FakePages;
        $this->registry = MacroRegistry::withBuiltins();
    }

    public function test_toc_lists_headings_with_the_renderer_anchors(): void
    {
        $page = $this->pages->add('DOCS', 'guide', 'Guide', '');
        $md = "{{toc}}\n\n# Title\n## Getting *started*\n### Install `it`\n#### Deep\n## Getting started\n```\n## not a heading\n```\n## Привет, мир!";

        $out = $this->expand($md, $page);

        $this->assertStringStartsWith(implode("\n", [
            '- [Getting started](#getting-started)',
            '  - [Install it](#install-it)',
            '- [Getting started](#getting-started-1)',
            '- [Привет, мир\!](#привет-мир)',
        ]), $out);
        $this->assertStringContainsString("```\n## not a heading\n```", $out);
    }

    public function test_children_lists_links(): void
    {
        $parent = $this->pages->add('DOCS', 'api', 'API', '');
        $this->pages->add('DOCS', 'auth', 'Auth [v2]', '', $parent);
        $this->pages->add('DOCS', 'errors', 'Errors', '', $parent);

        $out = $this->expand("Children:\n{{children}}", $parent);

        $this->assertSame("Children:\n- [Auth \\[v2\\]](/admin/screens/wiki-page?space=DOCS&slug=auth)\n- [Errors](/admin/screens/wiki-page?space=DOCS&slug=errors)", $out);
    }

    public function test_include_expands_nested_pages_and_stops_cycles_and_depth(): void
    {
        $a = $this->pages->add('DOCS', 'a', 'A', "A says\n{{include:b}}");
        $this->pages->add('DOCS', 'b', 'B', "B says\n{{include:OPS/c}}");
        $this->pages->add('OPS', 'c', 'C', "C says\n{{include:DOCS/a}}");
        $this->pages->add('OPS', 'spec', 'Spec', 'openapi: 3.0.0', kind: PageKind::OpenApi);

        $out = $this->expand("{{include:DOCS/b}}\n\n{{include:OPS/spec}}\n\n{{include:NOPE/x}}", $a);

        $this->assertSame(implode("\n", [
            'B says',
            'C says',
            '> **Warning** Страница DOCS/a включает саму себя',
            '',
            "```openapi\nopenapi: 3.0.0\n```",
            '',
            '> **Warning** Страница NOPE/x не найдена',
        ]), $out);

        $deep = $this->pages->add('D', 'root', 'Root', '');
        $this->pages->add('D', 'd1', 'D1', '{{include:D/d2}}');
        $this->pages->add('D', 'd2', 'D2', '{{include:D/d3}}');
        $this->pages->add('D', 'd3', 'D3', '{{include:D/d4}}');
        $this->pages->add('D', 'd4', 'D4', 'bottom');
        $this->assertStringContainsString('Слишком глубокое включение', $this->expand('{{include:D/d1}}', $deep, maxDepth: 2));
        $this->assertSame('bottom', $this->expand('{{include:D/d2}}', $deep, maxDepth: 3));
    }

    public function test_include_hides_pages_the_reader_may_not_see(): void
    {
        $page = $this->pages->add('DOCS', 'a', 'A', '');
        $this->pages->add('HR', 'salaries', 'Salaries', 'secret');
        $deny = new class extends PermissiveAccess
        {
            public function canView(?Authenticatable $user, Space $space): bool
            {
                return $space->key !== 'HR';
            }
        };

        $out = $this->expand('{{include:HR/salaries}}', $page, access: $deny);

        $this->assertSame('> **Warning** Страница HR/salaries не найдена', $out);
    }

    public function test_host_macros_and_patterns_skip_code_links_and_urls(): void
    {
        $page = $this->pages->add('GAL', 'notes', 'Notes', '');
        $this->registry->patternUsing('/\b([A-Z][A-Z0-9]+)-(\d+)\b/', fn (array $m) => '['.$m[0].'](/issues/'.$m[0].')');
        $this->registry->macro('status', fn (MacroCall $call) => '**'.strtoupper((string) $call->argument).'**'.($call->block ? ' (block)' : ''));

        $md = implode("\n", [
            'Fixed in GAL-12 and {{status:done}}, see `GAL-13`, [GAL-14](https://x.test/GAL-14) and https://x.test/browse/GAL-15.',
            '{{status: wip}}',
            '{{unknown:GAL-16}}',
            '~~~',
            'GAL-17 {{status:x}}',
            '~~~',
        ]);

        $this->assertSame(implode("\n", [
            'Fixed in [GAL-12](/issues/GAL-12) and **DONE**, see `GAL-13`, [GAL-14](https://x.test/GAL-14) and https://x.test/browse/GAL-15.',
            '**WIP** (block)',
            '{{unknown:[GAL-16](/issues/GAL-16)}}',
            '~~~',
            'GAL-17 {{status:x}}',
            '~~~',
        ]), $this->expand($md, $page));
    }

    public function test_a_failing_macro_shows_a_warning_instead_of_breaking_the_page(): void
    {
        $page = $this->pages->add('DOCS', 'a', 'A', '');
        $this->registry->macro('boom', fn () => throw new \RuntimeException('nope'));

        $this->assertSame('before *Макрос boom не выполнен* after', $this->expand('before {{boom}} after', $page));
    }

    public function test_the_container_registry_accepts_host_macros(): void
    {
        $registry = $this->app->make(MacroRegistry::class);
        $registry->macro('hello', fn () => 'Hello');

        $this->assertSame($registry, $this->app->make(MacroRegistry::class));
        $this->assertContains('hello', $registry->names());
        $this->assertContains('include', $registry->names());
        $this->expectException(\InvalidArgumentException::class);
        $registry->macro('bad name', fn () => '');
    }

    private function expand(string $markdown, Page $page, ?WikiAccess $access = null, int $maxDepth = 3): string
    {
        $context = new RenderContext($page, null, $this->pages, new PanelUrls, $access ?? new PermissiveAccess, $maxDepth, [$page->id]);

        return (new MacroExpander($this->registry))->expand($markdown, $context);
    }
}
