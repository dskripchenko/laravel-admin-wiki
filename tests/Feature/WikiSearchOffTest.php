<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdmin\Admin;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;

final class WikiSearchOffTest extends TestCase
{
    protected function defineAdditionalEnvironment($app): void
    {
        $app['config']->set('admin-wiki.search', false);
    }

    public function test_the_group_stays_out_of_the_palette_when_the_host_turns_it_off(): void
    {
        $keys = array_map(static fn ($provider): string => $provider->key(), $this->app->make(Admin::class)->getSearchProviders());

        $this->assertNotContains('wiki', $keys);
    }
}
