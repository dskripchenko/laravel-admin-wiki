<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Feature;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Services\Engagement;
use Dskripchenko\LaravelAdminWiki\Tests\TestCase;
use Illuminate\Foundation\Auth\User;

final class EngagementTest extends TestCase
{
    public function test_labels_are_normalised_and_replaced(): void
    {
        $page = $this->page($this->space(), 'Page');
        $engagement = $this->engagement();

        $this->assertSame(['api', 'how-to', 'v2.1', 'релиз'], $engagement->setLabels($page, ['API', ' How to ', 'v2.1', 'Релиз', 'api', '!!!', 42]));
        $engagement->addLabel($page, 'New');
        $engagement->removeLabel($page, 'API');
        $this->assertSame(['how-to', 'new', 'v2.1', 'релиз'], $engagement->labels($page));
        $this->assertSame(['Page'], $engagement->labelled('HOW-TO', null)->pluck('title')->all());
    }

    public function test_favourites_watches_and_recent_pages(): void
    {
        $space = $this->space();
        $a = $this->page($space, 'A');
        $b = $this->page($space, 'B');
        $ann = $this->user('1');
        $bob = $this->user('2');
        $engagement = $this->engagement();

        $engagement->favourite($a, $ann);
        $engagement->favourite($b, $ann);
        $engagement->favourite($b, $ann);
        $this->assertSame(['B', 'A'], $this->titles($engagement->favourites($ann)));
        $engagement->favourite($a, $ann, false);
        $this->assertFalse($engagement->isFavourite($a, $ann));

        $engagement->watch($a, $ann);
        $engagement->watch($space, $bob);
        $this->assertTrue($engagement->isWatching($a, $ann));
        $this->assertFalse($engagement->isWatching($a, $bob));
        $this->assertSame(['1', '2'], $engagement->watcherIds($a));
        $this->assertSame(['2'], $engagement->watcherIds($b));

        $engagement->recordView($a, $ann);
        $this->travel(1)->minutes();
        $engagement->recordView($b, $ann);
        $this->travel(1)->minutes();
        $engagement->recordView($a, $ann);
        $this->assertSame(['A', 'B'], $this->titles($engagement->recentlyViewed($ann)));

        // Trashed pages drop out of the personal lists.
        $this->tree()->trash($a);
        $this->assertSame(['B'], $this->titles($engagement->recentlyViewed($ann)));
    }

    private function engagement(): Engagement
    {
        return $this->app->make(Engagement::class);
    }

    private function user(string $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id]);

        return $user;
    }

    /**
     * @param  list<Page>  $pages
     * @return list<string>
     */
    private function titles(array $pages): array
    {
        return array_map(fn (Page $p) => $p->title, $pages);
    }
}
