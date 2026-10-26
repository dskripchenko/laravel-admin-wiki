<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Models\Favourite;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageLabel;
use Dskripchenko\LaravelAdminWiki\Models\PageView;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Models\Watch;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Labels, favourites, watches and recently viewed pages.
 */
class Engagement
{
    // Labels ------------------------------------------------------------------

    /** @return list<string> */
    public function labels(Page $page): array
    {
        return Cast::strings(PageLabel::query()->where('page_id', $page->id)->orderBy('label')->pluck('label'));
    }

    /**
     * Replaces the page's labels.
     *
     * @param  iterable<mixed>  $labels
     * @return list<string> the labels as stored
     */
    public function setLabels(Page $page, iterable $labels): array
    {
        $wanted = self::normalizeLabels($labels);
        $current = $this->labels($page);
        PageLabel::query()->where('page_id', $page->id)->whereIn('label', array_diff($current, $wanted))->delete();
        foreach (array_diff($wanted, $current) as $label) {
            PageLabel::query()->create(['page_id' => $page->id, 'label' => $label]);
        }

        return $this->labels($page);
    }

    public function addLabel(Page $page, string $label): void
    {
        $this->setLabels($page, [...$this->labels($page), $label]);
    }

    public function removeLabel(Page $page, string $label): void
    {
        $normalized = self::normalizeLabels([$label]);
        PageLabel::query()->where('page_id', $page->id)->whereIn('label', $normalized)->delete();
    }

    /**
     * Visible pages carrying the label.
     *
     * @return Builder<Page>
     */
    public function labelled(string $label, ?Authenticatable $user): Builder
    {
        $normalized = self::normalizeLabels([$label])[0] ?? '';

        return Page::query()->visibleTo($user)
            ->whereIn('id', PageLabel::query()->where('label', $normalized)->select('page_id'));
    }

    /**
     * Lower case, words joined with dashes, letters, digits, `_`, `.` and
     * `-` only, at most 64 characters; duplicates and empties dropped.
     *
     * @param  iterable<mixed>  $labels
     * @return list<string>
     */
    public static function normalizeLabels(iterable $labels): array
    {
        $out = [];
        foreach ($labels as $label) {
            if (! is_string($label)) {
                continue;
            }
            $label = mb_strtolower(trim($label));
            $label = (string) preg_replace('/\s+/u', '-', $label);
            $label = (string) preg_replace('/[^\p{L}\p{N}_.-]/u', '', $label);
            $label = mb_substr(trim($label, '-.'), 0, 64);
            if ($label !== '') {
                $out[$label] = $label;
            }
        }
        ksort($out);

        return array_values($out);
    }

    // Favourites --------------------------------------------------------------

    public function favourite(Page $page, Authenticatable $user, bool $on = true): void
    {
        $key = (string) UserKey::of($user);
        if ($on) {
            Favourite::query()->firstOrCreate(['user_id' => $key, 'page_id' => $page->id]);
        } else {
            Favourite::query()->where('user_id', $key)->where('page_id', $page->id)->delete();
        }
    }

    public function isFavourite(Page $page, ?Authenticatable $user): bool
    {
        $key = UserKey::of($user);

        return $key !== null && Favourite::query()->where('user_id', $key)->where('page_id', $page->id)->exists();
    }

    /**
     * The user's favourite pages they can still see, newest favourite first.
     *
     * @return list<Page>
     */
    public function favourites(Authenticatable $user, int $limit = 50): array
    {
        $ids = Cast::ints(Favourite::query()->where('user_id', (string) UserKey::of($user))->orderByDesc('id')->limit($limit * 2)->pluck('page_id'));

        return $this->visibleInOrder($ids, $user, $limit);
    }

    // Watches -----------------------------------------------------------------

    public function watch(Page|Space $target, Authenticatable $user, bool $on = true): void
    {
        $match = ['user_id' => (string) UserKey::of($user), 'target_type' => self::type($target), 'target_id' => $target->id];
        if ($on) {
            Watch::query()->firstOrCreate($match);
        } else {
            Watch::query()->where($match)->delete();
        }
    }

    public function isWatching(Page|Space $target, ?Authenticatable $user): bool
    {
        $key = UserKey::of($user);

        return $key !== null && Watch::query()
            ->where(['user_id' => $key, 'target_type' => self::type($target), 'target_id' => $target->id])
            ->exists();
    }

    /**
     * Users to notify about a change of the page: its watchers and the
     * watchers of its space.
     *
     * @return list<string>
     */
    public function watcherIds(Page $page): array
    {
        $ids = Watch::query()
            ->where(fn (Builder $q) => $q->where(['target_type' => Watch::PAGE, 'target_id' => $page->id]))
            ->orWhere(fn (Builder $q) => $q->where(['target_type' => Watch::SPACE, 'target_id' => $page->space_id]))
            ->pluck('user_id');
        $ids = array_values(array_unique(Cast::strings($ids)));
        sort($ids);

        return $ids;
    }

    // Recently viewed ---------------------------------------------------------

    public function recordView(Page $page, Authenticatable $user): void
    {
        PageView::query()->updateOrCreate(
            ['user_id' => (string) UserKey::of($user), 'page_id' => $page->id],
            ['viewed_at' => now()],
        );
    }

    /**
     * @return list<Page>
     */
    public function recentlyViewed(Authenticatable $user, int $limit = 20): array
    {
        $ids = PageView::query()->where('user_id', (string) UserKey::of($user))
            ->orderByDesc('viewed_at')->orderByDesc('id')->limit($limit * 2)->pluck('page_id');
        $ids = Cast::ints($ids);

        return $this->visibleInOrder($ids, $user, $limit);
    }

    /**
     * @param  list<int>  $ids
     * @return list<Page>
     */
    private function visibleInOrder(array $ids, Authenticatable $user, int $limit): array
    {
        $pages = Page::query()->visibleTo($user)->with('space')->whereIn('id', $ids)->get()->keyBy('id');
        $out = [];
        foreach ($ids as $id) {
            $page = $pages->get($id);
            if ($page instanceof Page) {
                $out[] = $page;
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    private static function type(Page|Space $target): string
    {
        return $target instanceof Page ? Watch::PAGE : Watch::SPACE;
    }
}
