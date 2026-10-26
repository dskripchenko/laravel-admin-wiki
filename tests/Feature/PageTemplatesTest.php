<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Exceptions\InvalidContent;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageTemplate;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageTemplates;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

final class PageTemplatesTest extends TestCase
{
    private const BODY = "# {{ customer | Customer name }} — {{title}}\n\nDate: {{date}}, by {{user}} in {{space}}.\n\n{{toc}}\n\nOwner: {{owner}}. Again: {{customer}}. Missing: [{{ nobody }}]";

    public function test_placeholders_skip_built_ins_and_macros_and_keep_labels(): void
    {
        $template = $this->templates()->create(null, 'Meeting', self::BODY, title: 'Meeting with {{customer}}');

        $this->assertSame(
            [['name' => 'customer', 'label' => 'Customer name'], ['name' => 'owner', 'label' => 'owner'], ['name' => 'nobody', 'label' => 'nobody']],
            $this->templates()->placeholders($template),
        );
    }

    public function test_a_page_is_created_from_a_template_with_its_values(): void
    {
        Carbon::setTestNow('2026-10-27 09:30:00');
        $space = $this->space();
        $parent = $this->page($space, 'Meetings');
        $template = $this->templates()->create(null, 'Meeting', self::BODY, title: 'Meeting with {{customer}} {{date}}');

        $page = $this->templates()->createPage($template, $space, ['customer' => ' ACME ', 'owner' => 'Ann', 'unknown' => 'x'], parent: $parent, user: $this->user('7'));

        $this->assertSame('Meeting with ACME 2026-10-27', $page->title);
        $this->assertSame($parent->id, $page->parent_id);
        $this->assertSame(
            "# ACME — Meeting with ACME 2026-10-27\n\nDate: 2026-10-27, by 7 in DOCS.\n\n{{toc}}\n\nOwner: Ann. Again: ACME. Missing: []",
            $page->body(),
        );
        $this->assertSame('Создана из шаблона «Meeting»', $page->currentVersion?->message);

        $titled = $this->templates()->createPage($template, $space, ['customer' => 'Umbrella'], 'Kick-off');
        $this->assertSame('Kick-off', $titled->title);
        $this->assertStringStartsWith('# Umbrella — Kick-off', $titled->body());
    }

    public function test_an_empty_title_pattern_falls_back_to_the_template_name(): void
    {
        $template = $this->templates()->create(null, 'Runbook', 'Steps', title: '{{title}}');

        $this->assertSame('Runbook', $this->templates()->createPage($template, $this->space(), [])->title);
    }

    public function test_space_templates_stay_in_their_space(): void
    {
        $docs = $this->space();
        $ops = $this->space('OPS');
        $global = $this->templates()->create(null, 'B global', 'x');
        $own = $this->templates()->create($ops, 'A ops only', 'y');

        $this->assertSame([$own->id, $global->id], array_map(static fn (PageTemplate $t): int => $t->id, $this->templates()->available($ops)));
        $this->assertSame([$global->id], array_map(static fn (PageTemplate $t): int => $t->id, $this->templates()->available($docs)));
        $this->expectException(WikiException::class);
        $this->templates()->createPage($own, $docs, []);
    }

    public function test_an_openapi_template_is_validated_once_filled(): void
    {
        $template = $this->templates()->create(null, 'API', "openapi: 3.0.3\ninfo:\n  title: {{ api | API name }}\n  version: 1.0.0\npaths: {}\n", PageKind::OpenApi);

        $page = $this->templates()->createPage($template, $this->space(), ['api' => 'Billing']);
        $this->assertStringContainsString('title: Billing', $page->body());

        $broken = $this->templates()->create(null, 'Broken', '{{ body }}', PageKind::OpenApi);
        $this->expectException(InvalidContent::class);
        $this->templates()->createPage($broken, $this->space('OPS'), ['body' => 'not a spec']);
    }

    public function test_new_from_template_on_the_space_and_page_screens(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::EDIT]);
        $space = $this->space();
        $home = $this->page($space, 'Home');
        $template = $this->templates()->create(null, 'Decision', "Decision: {{ decision | What was decided }}\n");

        $layout = (string) json_encode($this->getJson('/api/admin/wiki-space/state?space=DOCS')->json('payload'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('"name":"tpl_decision"', $layout);
        $this->assertStringContainsString('What was decided', $layout);

        $this->screen('wiki-space', 'createFromTemplate', ['space_id' => $space->id, 'template_id' => $template->id, 'template_title' => 'Use Postgres', 'tpl_decision' => 'PostgreSQL 17'])
            ->assertOk()->assertJsonPath('payload.redirect_url', '/admin/screens/wiki-page?space=DOCS&slug=use-postgres');
        $this->assertSame("Decision: PostgreSQL 17\n", Page::query()->where('slug', 'use-postgres')->firstOrFail()->body());

        $this->screen('wiki-page', 'createFromTemplate', ['page_id' => $home->id, 'template_id' => $template->id, 'template_title' => 'Use Valkey', 'tpl_decision' => 'Valkey'])->assertOk();
        $this->assertSame($home->id, Page::query()->where('slug', 'use-valkey')->firstOrFail()->parent_id);

        $this->screen('wiki-page', 'createFromTemplate', ['page_id' => $home->id, 'template_id' => 999])->assertStatus(422);
    }

    public function test_the_template_resource(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::MANAGE, Permissions::TEMPLATES.'.*']);
        $space = $this->space();

        $this->postResourceCreate('wiki-templates', ['name' => 'Meeting', 'kind' => 'markdown', 'title' => '', 'body' => 'Notes {{ topic }}'])->assertSuccessful();
        $this->postResourceCreate('wiki-templates', ['name' => 'Docs only', 'space_id' => $space->id, 'kind' => 'markdown', 'body' => 'x'])->assertSuccessful();
        $this->postResourceCreate('wiki-templates', ['name' => ' ', 'kind' => 'markdown', 'body' => 'x'])->assertStatus(422);

        $rows = $this->postResourceSearch('wiki-templates')->assertOk()->json('payload.data');
        $this->assertSame(['Docs only', 'Meeting'], array_column($rows, 'name'));
        $this->assertSame('{{title}}', PageTemplate::query()->where('name', 'Meeting')->value('title'));
    }

    public function test_a_global_template_needs_the_manage_permission(): void
    {
        $this->actingAsAdmin(permissions: [Permissions::VIEW, Permissions::TEMPLATES.'.*']);

        $this->postResourceCreate('wiki-templates', ['name' => 'Meeting', 'kind' => 'markdown', 'body' => 'x'])->assertForbidden();
        $this->assertSame(0, PageTemplate::query()->count());
    }

    private function templates(): PageTemplates
    {
        return $this->app->make(PageTemplates::class);
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function screen(string $slug, string $method, array $payload): TestResponse
    {
        return $this->postJson('/api/admin/'.$slug.'/runMethod', ['method' => $method, 'payload' => $payload]);
    }
}
