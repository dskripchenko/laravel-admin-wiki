<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens;

use Dskripchenko\LaravelAdmin\Action\Button;
use Dskripchenko\LaravelAdmin\Action\ModalAction;
use Dskripchenko\LaravelAdmin\Field\Input;
use Dskripchenko\LaravelAdmin\Field\Select;
use Dskripchenko\LaravelAdmin\Infolist\BadgeEntry;
use Dskripchenko\LaravelAdmin\Infolist\TextEntry;
use Dskripchenko\LaravelAdmin\Layout\Layout;
use Dskripchenko\LaravelAdmin\Permission\PermissionCheck;
use Dskripchenko\LaravelAdmin\Resource\ActionFailedException;
use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns\HandlesTemplates;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;
use Dskripchenko\LaravelAdminWiki\Services\Engagement;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Dskripchenko\LaravelAdminWiki\Services\PageTree;
use Dskripchenko\LaravelAdminWiki\Services\TreeNode;

/**
 * A space: `/screens/wiki-space?space=KEY` — its page tree, its trash and
 * the space-level actions.
 *
 * The tree is drawn as a nested list of links. The core's tree view serves
 * whole hierarchical resources ordered by label; it can be neither scoped to
 * one space by the page address nor ordered by the pages' positions.
 */
class WikiSpaceScreen extends WikiScreen
{
    use HandlesTemplates;

    private ?Space $space = null;

    private bool $resolved = false;

    public static function slug(): string
    {
        return 'wiki-space';
    }

    public function name(): string
    {
        return $this->space()->name ?? __('Пространство вики');
    }

    /**
     * Named by the page or space: a title is shown as written, even one
     * that matches a translation key.
     */
    public function translatesName(): bool
    {
        return $this->space() === null;
    }

    public function description(): ?string
    {
        return $this->space()?->key;
    }

    public function query(mixed ...$params): array
    {
        $space = $this->space();
        if ($space === null) {
            return ['found' => false];
        }
        $owner = $space->owner_id === null ? null : (app(UserDirectory::class)->names([$space->owner_id])[$space->owner_id] ?? $space->owner_id);

        return [
            'found' => true,
            'space_id' => $space->id,
            'key' => $space->key,
            'name' => $space->name,
            'type' => $space->type->value,
            'owner' => $owner,
            'status' => $space->isArchived() ? 'archived' : 'active',
            'pages' => Page::query()->visibleTo($this->user())->where('space_id', $space->id)->count(),
            'watching' => app(Engagement::class)->isWatching($space, $this->user()),
            'trash' => $this->trash($space),
        ];
    }

    public function layout(): array
    {
        $space = $this->space();
        if ($space === null) {
            return [Layout::markdown(__('Пространство не найдено или нет доступа.'))];
        }

        $layout = [
            Layout::infolist([
                TextEntry::make('key')->label(__('Ключ'))->copyable(),
                BadgeEntry::make('type')->label(__('Тип'))->labels(SpaceType::labels()),
                TextEntry::make('owner')->label(__('Владелец')),
                TextEntry::make('pages')->label(__('Страниц')),
                BadgeEntry::make('status')->label(__('Статус'))
                    ->colors(['active' => 'success', 'archived' => 'warning'])
                    ->labels(['active' => 'Активно', 'archived' => 'В архиве']),
            ])->layout('grid'),
        ];
        if (trim((string) $space->description) !== '') {
            $layout[] = Layout::markdown((string) $space->description);
        }
        $tabs = [
            __('Страницы') => [Layout::markdown(fn (): string => $this->treeMarkdown($space))],
            __('Корзина') => [Layout::markdown(fn (): string => $this->trashMarkdown($space))],
        ];
        if ($this->administers($space)) {
            $tabs[__('Ограничения страниц')] = [Layout::markdown(fn (): string => $this->restrictedMarkdown($space))];
        }
        $layout[] = Layout::tabs($tabs);

        return $layout;
    }

    public function commandBar(): array
    {
        $space = $this->space();
        if ($space === null) {
            return [];
        }
        $canEdit = $this->canEdit($space);
        $user = $this->user();
        $trash = [];
        foreach ($this->trash($space) as $row) {
            $trash[(string) $row['id']] = $row['title'].' · '.substr((string) $row['deleted_at'], 0, 16);
        }

        return [
            ModalAction::make(__('Новая страница'))->withName('create_page')->method('createPage')->icon('file-plus')->primary()
                ->permission(Permissions::EDIT)->canSee($canEdit)->fields([
                    Input::make('page_title')->title(__('Заголовок'))->required(),
                    Select::make('page_kind')->title(__('Вид'))->options(PageKind::labels())->default(PageKind::Markdown->value)->required(),
                    Select::make('page_parent')->title(__('Родитель (пусто — корень)'))->options($this->parentOptions($space))->searchable(),
                ]),
            ...$this->templateActions($space, $canEdit, $this->parentOptions($space)),
            ModalAction::make(__('Восстановить из корзины'))->withName('restore_page')->method('restorePage')
                ->permission(Permissions::EDIT)->canSee($canEdit && $trash !== [])->fields([
                    Select::make('trashed_page')->title(__('Страница'))->options($trash)->required(),
                ]),
            Button::make(app(Engagement::class)->isWatching($space, $user) ? __('Не следить') : __('Следить'))
                ->withName('watch')->method('toggleWatch')->icon('eye'),
            ModalAction::make(__('Снять ограничения страницы'))->withName('lift_restrictions')->method('liftRestrictions')
                ->permission(Permissions::MANAGE)->canSee($this->administers($space) && app(PageRestrictions::class)->restricted($space) !== [])->fields([
                    Select::make('restricted_page')->title(__('Страница'))->options($this->restrictedOptions($space))->required(),
                ]),
            Button::make($space->isArchived() ? __('Вернуть из архива') : __('В архив'))->withName('archive')->method('toggleArchive')
                ->permission(Permissions::MANAGE)->canSee($user !== null && $this->access()->canAdminister($user, $space))
                ->confirm(__('Изменить архивный статус пространства?')),
        ];
    }

    /**
     * Creates an empty page in the space.
     *
     * @input integer $space_id The space.
     * @input string $page_title The title of the new page.
     * @input string ?$page_kind The kind of the page [markdown, openapi]
     * @input integer ?$page_parent The parent page; absent puts it at the root.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function createPage(array $state): array
    {
        $space = $this->spaceOf($state);
        $user = $this->assertCanEdit($space);
        $parentId = $state['page_parent'] ?? null;
        $parent = null;
        if ($parentId !== null && $parentId !== '') {
            $parent = $this->visiblePage($parentId);
            if ($parent === null || $parent->space_id !== $space->id) {
                throw new ActionFailedException(__('Родительская страница не найдена'));
            }
        }
        $kind = PageKind::tryFrom(is_string($state['page_kind'] ?? null) ? $state['page_kind'] : '') ?? PageKind::Markdown;
        $body = $kind === PageKind::OpenApi ? "openapi: 3.0.3\ninfo:\n  title: API\n  version: 1.0.0\npaths: {}\n" : '';
        $title = is_string($state['page_title'] ?? null) ? $state['page_title'] : '';
        $page = $this->attempt(fn () => app(PageTree::class)->createPage($space, $title, $body, $kind, $parent, $user));

        return ['message' => __('Страница создана'), 'redirect_url' => $this->urls()->page($space->key, $page->slug)];
    }

    /**
     * Creates a page in the space from a template. The values of the template's placeholders come as `tpl_{name}`.
     *
     * @input integer $space_id The space.
     * @input integer $template_id The template.
     * @input string ?$template_title The title; empty takes the pattern of the template.
     * @input integer ?$template_parent The parent page; absent puts it at the root.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function createFromTemplate(array $state): array
    {
        $space = $this->spaceOf($state);
        $parentId = $state['template_parent'] ?? null;
        $parent = null;
        if ($parentId !== null && $parentId !== '') {
            $parent = $this->visiblePage($parentId);
            if ($parent === null || $parent->space_id !== $space->id) {
                throw new ActionFailedException(__('Родительская страница не найдена'));
            }
        }

        return $this->createFromTemplateIn($space, $parent, $state);
    }

    /**
     * Brings a page back from the trash of the space, with the subpages trashed together with it.
     *
     * @input integer $space_id The space.
     * @input integer $trashed_page The page in the trash.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function restorePage(array $state): array
    {
        $space = $this->spaceOf($state);
        $user = $this->assertCanEdit($space);
        $id = $state['trashed_page'] ?? null;
        $page = is_numeric($id) ? Page::onlyTrashed()->visibleTo($this->user())->where('space_id', $space->id)->find((int) $id) : null;
        if ($page === null) {
            throw new ActionFailedException(__('Страница не найдена в корзине'));
        }
        $ids = $this->attempt(fn () => app(PageTree::class)->restore($page, $user));

        return ['message' => __('Восстановлено страниц: :count', ['count' => count($ids)]), 'refresh' => true];
    }

    /**
     * Starts or stops the person's watching of the space.
     *
     * @input integer $space_id The space.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function toggleWatch(array $state): array
    {
        $space = $this->spaceOf($state);
        $user = $this->user() ?? throw new ActionFailedException(__('Войдите в панель'));
        $engagement = app(Engagement::class);
        $on = ! $engagement->isWatching($space, $user);
        $engagement->watch($space, $user, $on);

        return ['message' => $on ? __('Вы следите за пространством') : __('Вы больше не следите за пространством'), 'refresh' => true];
    }

    /**
     * Archives the space, or brings it back from the archive.
     *
     * @input integer $space_id The space.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function toggleArchive(array $state): array
    {
        $space = $this->spaceOf($state);
        $this->assertCanAdminister($space);
        app(PageTree::class)->archiveSpace($space, ! $space->isArchived());

        return ['message' => $space->isArchived() ? __('Пространство в архиве') : __('Пространство возвращено из архива'), 'refresh' => true];
    }

    /**
     * Lifts both restrictions of a page: the way out when a page was restricted to people who left.
     *
     * @input integer $space_id The space.
     * @input integer $restricted_page The restricted page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function liftRestrictions(array $state): array
    {
        $space = $this->spaceOf($state);
        $user = $this->assertCanAdminister($space);
        $id = $state['restricted_page'] ?? null;
        $page = is_numeric($id) ? Page::withTrashed()->where('space_id', $space->id)->find((int) $id) : null;
        if ($page === null) {
            throw new ActionFailedException(__('Страница не найдена'));
        }
        $restrictions = app(PageRestrictions::class);
        $restrictions->set($page, RestrictionType::View, [], $user);
        $restrictions->set($page, RestrictionType::Edit, [], $user);

        return ['message' => __('Ограничения сняты'), 'refresh' => true];
    }

    protected function space(): ?Space
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $id = self::input('space_id');
            $this->space = is_numeric($id)
                ? Space::query()->visibleTo($this->user())->find((int) $id)
                : $this->visibleSpace(self::queryString('space'));
        }

        return $this->space;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function spaceOf(array $state): Space
    {
        $id = $state['space_id'] ?? null;
        $space = is_numeric($id) ? Space::query()->visibleTo($this->user())->find((int) $id) : null;
        if ($space === null) {
            throw new ActionFailedException(__('Пространство не найдено'));
        }

        return $space;
    }

    /**
     * The batch roots in the trash: what a user restores.
     *
     * @return list<array{id: int, title: string, slug: string, deleted_at: string|null}>
     */
    private function trash(Space $space): array
    {
        $trashed = Page::onlyTrashed()->visibleTo($this->user())->where('space_id', $space->id)->orderByDesc('deleted_at')->orderByDesc('id')
            ->get(['id', 'parent_id', 'title', 'slug', 'trash_batch', 'deleted_at']);
        $byBatch = [];
        foreach ($trashed as $page) {
            $byBatch[(string) $page->trash_batch][$page->id] = true;
        }
        $rows = [];
        foreach ($trashed as $page) {
            if ($page->parent_id !== null && isset($byBatch[(string) $page->trash_batch][$page->parent_id])) {
                continue;
            }
            $rows[] = ['id' => $page->id, 'title' => $page->title, 'slug' => $page->slug, 'deleted_at' => self::datetime($page->deleted_at)];
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    private function parentOptions(Space $space): array
    {
        $options = [];
        foreach (TreeNode::flatten(app(PageTree::class)->visibleTree($space, $this->user())) as $node) {
            $options[$node->page->id] = str_repeat('— ', $node->depth).$node->page->title;
        }

        return $options;
    }

    private function treeMarkdown(Space $space): string
    {
        $lines = [];
        foreach (TreeNode::flatten(app(PageTree::class)->visibleTree($space, $this->user())) as $node) {
            $page = $node->page;
            $suffix = ($page->id === $space->home_page_id ? ' · *'.__('домашняя').'*' : '')
                .($page->isArchived() ? ' · *'.__('в архиве').'*' : '')
                .($page->kind === PageKind::OpenApi ? ' · `openapi`' : '');
            $lines[] = str_repeat('  ', $node->depth).'- '.Markdown::link($page->title, $this->urls()->page($space->key, $page->slug)).$suffix;
        }

        return $lines === [] ? (string) __('В пространстве ещё нет страниц.') : implode("\n", $lines);
    }

    private function administers(Space $space): bool
    {
        $user = $this->user();

        return $user !== null && PermissionCheck::allows(Permissions::MANAGE) && $this->access()->canAdminister($user, $space);
    }

    /**
     * @return array<int, string>
     */
    private function restrictedOptions(Space $space): array
    {
        $options = [];
        foreach (app(PageRestrictions::class)->restricted($space) as $row) {
            $options[$row['page_id']] = $row['title'];
        }

        return $options;
    }

    private function restrictedMarkdown(Space $space): string
    {
        $rows = app(PageRestrictions::class)->restricted($space);
        if ($rows === []) {
            return (string) __('В пространстве нет страниц с ограничениями.');
        }
        $lines = ['| '.__('Страница').' | '.__('Просмотр').' | '.__('Правка').' |', '|---|---|---|'];
        foreach ($rows as $row) {
            $lines[] = '| '.Markdown::cell($row['title']).' | '.Markdown::cell(implode(', ', $row['view'])).' | '.Markdown::cell(implode(', ', $row['edit'])).' |';
        }

        return implode("\n", $lines);
    }

    private function trashMarkdown(Space $space): string
    {
        $rows = $this->trash($space);
        if ($rows === []) {
            return (string) __('Корзина пуста.');
        }
        $lines = ['| '.__('Страница').' | '.__('Удалена').' |', '|---|---|'];
        foreach ($rows as $row) {
            $lines[] = '| '.Markdown::cell($row['title']).' | '.substr((string) $row['deleted_at'], 0, 16).' |';
        }

        return implode("\n", $lines);
    }
}
