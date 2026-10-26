<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens;

use Dskripchenko\LaravelAdmin\Layout\Layout;
use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;
use Dskripchenko\LaravelAdminWiki\Services\Engagement;
use Dskripchenko\LaravelAdminWiki\Support\Cast;

/**
 * The wiki's entry point, `/screens/wiki`: the spaces the user may see,
 * their favourites and recently viewed pages.
 */
class WikiHomeScreen extends WikiScreen
{
    public static function slug(): string
    {
        return 'wiki';
    }

    public function name(): string
    {
        return __('Вики');
    }

    /** @var array{spaces: list<array{id: int, key: string, name: string, type: string, archived: bool, url: string}>, favourites: list<array{id: int, title: string, space: string, url: string}>, recent: list<array{id: int, title: string, space: string, url: string}>}|null */
    private ?array $state = null;

    /**
     * @return array{spaces: list<array{id: int, key: string, name: string, type: string, archived: bool, url: string}>, favourites: list<array{id: int, title: string, space: string, url: string}>, recent: list<array{id: int, title: string, space: string, url: string}>}
     */
    public function query(mixed ...$params): array
    {
        return $this->state ??= $this->build();
    }

    /**
     * @return array{spaces: list<array{id: int, key: string, name: string, type: string, archived: bool, url: string}>, favourites: list<array{id: int, title: string, space: string, url: string}>, recent: list<array{id: int, title: string, space: string, url: string}>}
     */
    private function build(): array
    {
        $user = $this->user();
        $engagement = app(Engagement::class);
        $limit = max(1, Cast::config('admin-wiki.panel.recent_limit', 20));
        $row = fn (Page $page): array => [
            'id' => $page->id,
            'title' => $page->title,
            'space' => $page->space->key,
            'url' => $this->urls()->page($page->space->key, $page->slug),
        ];

        return [
            'spaces' => array_values(Space::query()->visibleTo($user)->orderBy('name')->get()->map(fn (Space $s): array => [
                'id' => $s->id,
                'key' => $s->key,
                'name' => $s->name,
                'type' => $s->type->value,
                'archived' => $s->isArchived(),
                'url' => $this->urls()->space($s->key),
            ])->all()),
            'favourites' => $user === null ? [] : array_map($row, $engagement->favourites($user, $limit)),
            'recent' => $user === null ? [] : array_map($row, $engagement->recentlyViewed($user, $limit)),
        ];
    }

    public function layout(): array
    {
        return [
            Layout::tabs([
                __('Пространства') => [Layout::markdown(fn (): string => $this->spaces())],
                __('Избранное') => [Layout::markdown(fn (): string => $this->pages('favourites', (string) __('В избранном пока пусто.')))],
                __('Недавние') => [Layout::markdown(fn (): string => $this->pages('recent', (string) __('Вы ещё не открывали страниц.')))],
            ]),
        ];
    }

    private function spaces(): string
    {
        $state = $this->query();
        if ($state['spaces'] === []) {
            return (string) __('Пространств пока нет.');
        }
        $types = SpaceType::labels();
        $lines = ['| '.__('Ключ').' | '.__('Пространство').' | '.__('Тип').' |', '|---|---|---|'];
        foreach ($state['spaces'] as $space) {
            $lines[] = '| '.$space['key'].' | '.Markdown::cell(Markdown::link($space['name'], $space['url']))
                .($space['archived'] ? ' *('.__('в архиве').')*' : '').' | '.Markdown::cell(Cast::string(__($types[$space['type']] ?? $space['type']))).' |';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  'favourites'|'recent'  $key
     */
    private function pages(string $key, string $empty): string
    {
        $rows = $this->query()[$key];
        if ($rows === []) {
            return $empty;
        }

        return implode("\n", array_map(static fn (array $r): string => '- '.Markdown::link($r['title'], $r['url']).' · '.$r['space'], $rows));
    }
}
