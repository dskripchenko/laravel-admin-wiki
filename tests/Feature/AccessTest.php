<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Access\PermissiveAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Rendering\PageRenderer;
use Dskripchenko\LaravelAdminWiki\Tests\Fixtures\RestrictedAccess;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;

final class AccessTest extends TestCase
{
    protected function defineAdditionalEnvironment($app): void
    {
        $app['config']->set('admin-wiki.access', RestrictedAccess::class);
    }

    public function test_the_configured_implementation_is_bound(): void
    {
        $this->assertInstanceOf(RestrictedAccess::class, $this->app->make(WikiAccess::class));
    }

    public function test_visibility_is_filtered_in_sql(): void
    {
        $ann = $this->user('1');
        $bob = $this->user('2');
        $team = $this->space('TEAM');
        $mine = $this->tree()->createSpace('ANN', 'Ann', SpaceType::Personal, owner: $ann);
        $this->page($team, 'Team page');
        $this->page($mine, 'Diary');

        $query = Space::query()->visibleTo($bob);
        $this->assertStringContainsString('"type" != ?', $query->toSql());
        $this->assertSame(['TEAM'], $query->pluck('key')->all());
        $this->assertSame(['ANN', 'TEAM'], Space::query()->visibleTo($ann)->orderBy('key')->pluck('key')->all());
        $this->assertSame(['Team page'], Page::query()->visibleTo($bob)->pluck('title')->all());
        $this->assertSame(['Team page'], Page::query()->visibleTo(null)->pluck('title')->all());
        $this->assertSame(2, Page::query()->visibleTo($ann)->count());
        // Paginates on the database side.
        $this->assertSame(1, Page::query()->visibleTo($bob)->paginate(10)->total());
    }

    public function test_an_included_page_from_a_hidden_space_is_not_shown(): void
    {
        $ann = $this->user('1');
        $team = $this->space('TEAM');
        $mine = $this->tree()->createSpace('ANN', 'Ann', SpaceType::Personal, owner: $ann);
        $this->page($mine, 'Diary', 'secret');
        $page = $this->page($team, 'Team page', '{{include:ANN/diary}}');

        $renderer = $this->app->make(PageRenderer::class);

        $this->assertSame('secret', $renderer->render($page, $ann));
        $this->assertSame('> **Warning** Страница ANN/diary не найдена', $renderer->render($page, $this->user('2')));
    }

    public function test_the_permissive_default(): void
    {
        $access = new PermissiveAccess;
        $space = $this->space();

        $this->assertTrue($access->canView(null, $space));
        $this->assertFalse($access->canEdit(null, $space));
        $this->assertTrue($access->canEdit($this->user('1'), $space));
        $this->assertTrue($access->canAdminister($this->user('1'), $space));
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }
}
