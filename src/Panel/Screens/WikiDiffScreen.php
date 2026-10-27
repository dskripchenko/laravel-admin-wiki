<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens;

use Dskripchenko\LaravelAdmin\Infolist\TextEntry;
use Dskripchenko\LaravelAdmin\Layout\Layout;
use Dskripchenko\LaravelAdminWiki\Diff\DiffResult;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;
use Dskripchenko\LaravelAdminWiki\Services\PageEditor;
use Dskripchenko\LaravelAdminWiki\Services\PageReviews;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;

/**
 * Changes between two versions:
 * `/screens/wiki-diff?space=KEY&slug=…&from=N&to=M`.
 *
 * The state carries the structured hunks (lines with word segments) for a
 * diff component; the page shows the unified text form in a code block,
 * since the panel has no diff view of its own yet.
 */
class WikiDiffScreen extends WikiScreen
{
    /** @var array{page: Page, from: PageVersion, to: PageVersion, diff: DiffResult}|false|null */
    private array|false|null $data = null;

    public static function slug(): string
    {
        return 'wiki-diff';
    }

    public function name(): string
    {
        $data = $this->data();

        return $data === null ? __('Сравнение версий') : __('Изменения: :title', ['title' => $data['page']->title]);
    }

    /**
     * Named by the page or space: a title is shown as written, even one
     * that matches a translation key.
     */
    public function translatesName(): bool
    {
        return $this->data() === null;
    }

    public function description(): ?string
    {
        $data = $this->data();

        return $data === null ? null : 'v'.$data['from']->number.' → v'.$data['to']->number;
    }

    public function query(mixed ...$params): array
    {
        $data = $this->data();
        if ($data === null) {
            return ['found' => false];
        }

        return [
            'found' => true,
            'page_id' => $data['page']->id,
            'from' => $data['from']->number,
            'to' => $data['to']->number,
            'title_changed' => $data['from']->title !== $data['to']->title,
            'from_title' => $data['from']->title,
            'to_title' => $data['to']->title,
            'summary' => __('+:added −:removed строк', ['added' => $data['diff']->added, 'removed' => $data['diff']->removed]),
            ...$data['diff']->toArray(),
            'unified' => $data['diff']->unified('v'.$data['from']->number, 'v'.$data['to']->number),
        ];
    }

    public function layout(): array
    {
        $data = $this->data();
        if ($data === null) {
            return [Layout::markdown(__('Версии не найдены или нет доступа.'))];
        }
        $page = $data['page'];
        $back = Markdown::link($page->title, $this->urls()->page($page->space->key, $page->slug));

        return [
            Layout::markdown($back),
            Layout::infolist([
                TextEntry::make('summary')->label(__('Итого')),
                TextEntry::make('from_title')->label(__('Заголовок в старой версии')),
                TextEntry::make('to_title')->label(__('Заголовок в новой версии')),
            ])->layout('grid'),
            $data['diff']->isEmpty()
                ? Layout::markdown(__('Текст версий совпадает.'))
                : Layout::code($data['diff']->unified('v'.$data['from']->number, 'v'.$data['to']->number), 'diff')->maxHeight('75vh'),
        ];
    }

    /**
     * @return array{page: Page, from: PageVersion, to: PageVersion, diff: DiffResult}|null
     */
    private function data(): ?array
    {
        if ($this->data === null) {
            $this->data = $this->load() ?? false;
        }

        return $this->data === false ? null : $this->data;
    }

    /**
     * Whether the user reviews the page's version waiting for approval.
     */
    private function reviews(Page $page): bool
    {
        $user = $this->user();
        $review = app(PageReviews::class)->latest($page);

        return $user !== null && $review !== null && $review->isOpen()
            && in_array(UserKey::of($user), PageReviews::reviewerIds($review), true);
    }

    /**
     * @return array{page: Page, from: PageVersion, to: PageVersion, diff: DiffResult}|null
     */
    private function load(): ?array
    {
        $space = $this->visibleSpace(self::queryString('space'));
        $from = self::queryString('from');
        $to = self::queryString('to');
        if ($space === null || ! ctype_digit($from) || ! ctype_digit($to)) {
            return null;
        }
        /** @var Page|null $page */
        $page = $space->pages()->where('slug', self::queryString('slug'))->first();
        if ($page === null) {
            return null;
        }
        $page->setRelation('space', $space);
        if (! $this->pageAccess()->canView($this->user(), $page)) {
            return null;
        }
        // Versions newer than the current one wait for approval: editors only.
        $current = Cast::int(PageVersion::query()->whereKey($page->current_version_id)->value('number'));
        if (max((int) $from, (int) $to) > $current && ! $this->canEdit($page) && ! $this->reviews($page)) {
            return null;
        }
        $versions = PageVersion::query()->where('page_id', $page->id)->whereIn('number', [(int) $from, (int) $to])->get()->keyBy('number');
        $old = $versions->get((int) $from);
        $new = $versions->get((int) $to);
        if (! $old instanceof PageVersion || ! $new instanceof PageVersion) {
            return null;
        }

        return ['page' => $page, 'from' => $old, 'to' => $new, 'diff' => app(PageEditor::class)->diff($old, $new)];
    }
}
