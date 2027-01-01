<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens;

use Dskripchenko\LaravelAdmin\Action\Button;
use Dskripchenko\LaravelAdmin\Action\DropDown;
use Dskripchenko\LaravelAdmin\Action\ModalAction;
use Dskripchenko\LaravelAdmin\Field\Code;
use Dskripchenko\LaravelAdmin\Field\Input;
use Dskripchenko\LaravelAdmin\Field\Markdown as MarkdownField;
use Dskripchenko\LaravelAdmin\Field\Number;
use Dskripchenko\LaravelAdmin\Field\Select;
use Dskripchenko\LaravelAdmin\Field\Switcher;
use Dskripchenko\LaravelAdmin\Field\TagsInput;
use Dskripchenko\LaravelAdmin\Infolist\BadgeEntry;
use Dskripchenko\LaravelAdmin\Infolist\TextEntry;
use Dskripchenko\LaravelAdmin\Layout\Layout;
use Dskripchenko\LaravelAdmin\Resource\ActionFailedException;
use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\PageStatus;
use Dskripchenko\LaravelAdminWiki\Exceptions\EditConflict;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns\HandlesComments;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns\HandlesProposals;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns\HandlesRestrictions;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns\HandlesReview;
use Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns\HandlesTemplates;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;
use Dskripchenko\LaravelAdminWiki\Rendering\PageRenderer;
use Dskripchenko\LaravelAdminWiki\Services\Engagement;
use Dskripchenko\LaravelAdminWiki\Services\PageEditor;
use Dskripchenko\LaravelAdminWiki\Services\PageHelp;
use Dskripchenko\LaravelAdminWiki\Services\PageTree;
use Dskripchenko\LaravelAdminWiki\Services\TreeNode;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Illuminate\Http\JsonResponse;

/**
 * One wiki page: `/screens/wiki-page?space=KEY&slug=…`.
 *
 * Shows the rendered page with breadcrumbs, children and history; edits in
 * a modal (save a draft or publish against the version the edit started
 * from), restores versions, moves, copies, labels, archives and trashes.
 */
class WikiPageScreen extends WikiScreen
{
    use HandlesComments;
    use HandlesProposals;
    use HandlesRestrictions;
    use HandlesReview;
    use HandlesTemplates;

    private const EDIT_MODAL = 'wiki-edit';

    private ?Page $page = null;

    private bool $resolved = false;

    public static function slug(): string
    {
        return 'wiki-page';
    }

    public function name(): string
    {
        return $this->page()->title ?? __('Страница вики');
    }

    /**
     * Named by the page or space: a title is shown as written, even one
     * that matches a translation key.
     */
    public function translatesName(): bool
    {
        return $this->page() === null;
    }

    public function description(): ?string
    {
        $page = $this->page();
        if ($page === null) {
            return null;
        }

        return $page->space->name.' · '.__('версия :number', ['number' => $page->currentVersion->number ?? 0]);
    }

    public function query(mixed ...$params): array
    {
        $page = $this->page();
        if ($page === null) {
            return ['found' => false];
        }
        $user = $this->user();
        $engagement = app(Engagement::class);
        if ($user !== null) {
            $engagement->recordView($page, $user);
        }
        $draft = app(PageEditor::class)->draft($page, $user);
        $current = $page->currentVersion;
        $versions = $this->versions($page);
        $labels = $engagement->labels($page);

        return [
            'found' => true,
            'page_id' => $page->id,
            'space' => $page->space->key,
            'slug' => $page->slug,
            'title' => $page->title,
            'kind' => $page->kind->value,
            'version' => $current->number ?? 0,
            'updated_at' => self::datetime($current?->created_at),
            'author' => $versions[0]['author'] ?? null,
            'status' => $page->isArchived() ? 'archived' : 'current',
            'labels' => $labels,
            'labels_text' => implode(', ', $labels),
            'help_key' => $page->help_key,
            'favourite' => $engagement->isFavourite($page, $user),
            'watching' => $engagement->isWatching($page, $user),
            'has_draft' => $draft !== null,
            'draft_saved_at' => self::datetime($draft?->updated_at),
            // The edit form opens on the user's draft when there is one, and
            // remembers the version that draft started from; otherwise on
            // the version waiting for approval, or the current one.
            'edit_title' => $draft->title ?? $this->headVersion($page)->title ?? $page->title,
            'body' => $draft->body ?? $this->headVersion($page)->body ?? '',
            'base_version_id' => $draft->base_version_id ?? $this->headVersion($page)->id ?? null,
            'current_version_id' => $page->current_version_id,
            'message' => '',
            'children' => array_map(fn (Page $child): array => [
                'id' => $child->id,
                'title' => $child->title,
                'slug' => $child->slug,
                'url' => $this->urls()->page($page->space->key, $child->slug),
            ], $page->children()->visibleTo($user)->get()->all()),
            'versions' => $versions,
            'proposals' => $this->proposalState($page),
            'comments' => $this->commentState($page),
            'restrictions' => $this->restrictionState($page),
            ...$this->reviewState($page),
        ];
    }

    public function layout(): array
    {
        $page = $this->page();
        if ($page === null) {
            return [Layout::markdown(__('Страница не найдена или нет доступа. Откройте её из дерева пространства.'))];
        }

        $layout = [
            Layout::markdown(fn (): string => $this->breadcrumbs($page)),
            Layout::infolist([
                TextEntry::make('version')->label(__('Версия')),
                TextEntry::make('updated_at')->label(__('Изменена'))->asDateTime(),
                TextEntry::make('author')->label(__('Автор')),
                TextEntry::make('labels_text')->label(__('Метки')),
                ...($this->canEdit($page) ? [TextEntry::make('help_key')->label(__('Подсказка для экрана'))] : []),
                BadgeEntry::make('status')->label(__('Статус'))
                    ->colors(['current' => 'success', 'archived' => 'warning'])
                    ->labels(['current' => 'Актуальна', 'archived' => 'В архиве']),
                BadgeEntry::make('page_status')->label(__('Согласование'))
                    ->colors(['draft' => 'warning', 'in_review' => 'info', 'published' => 'success', 'outdated' => 'danger'])
                    ->labels(PageStatus::labels()),
                TextEntry::make('draft_saved_at')->label(__('Ваш черновик'))->asDateTime(),
            ])->layout('grid'),
            ...$this->notes($page),
            Layout::tabs([
                __('Страница') => [
                    Layout::markdown(fn (): string => app(PageRenderer::class)->render($page, $this->user()))->toc(),
                ],
                __('Подстраницы') => [Layout::markdown(fn (): string => $this->childrenList($page))],
                __('История') => [Layout::markdown(fn (): string => $this->history($page))],
                __('Комментарии (:count)', ['count' => $this->openThreadCount($page)]) => $this->commentsTab($page),
                __('Предложения (:count)', ['count' => count($this->openProposals($page))]) => $this->proposalsTab($page),
                ...($this->hasReviewTab($page) ? [__('Согласование') => $this->reviewTab($page)] : []),
            ]),
        ];

        if ($this->canEdit($page)) {
            $body = $page->kind === PageKind::OpenApi
                ? Code::make('body')->title(__('Спецификация (YAML или JSON)'))->language('yaml')->height(520)
                : MarkdownField::make('body')->title(__('Текст'))->height('520px');
            $layout[] = Layout::modal(__('Правка страницы'), [
                Input::make('edit_title')->title(__('Заголовок'))->required(),
                $body,
                Input::make('message')->title(__('Что изменено (необязательно)')),
            ])->withId(self::EDIT_MODAL)->size('xl')->footer([
                Button::make(__('Отмена'))->withName('cancel'),
                Button::make(__('Сохранить черновик'))->withName('save_draft')->method('saveDraft')->permission(Permissions::EDIT),
                Button::make(__('Опубликовать'))->withName('publish')->method('publish')->permission(Permissions::EDIT)->primary(),
            ]);
        }

        return $layout;
    }

    public function commandBar(): array
    {
        $page = $this->page();
        if ($page === null) {
            return [];
        }
        $canEdit = $this->canEdit($page);
        $engagement = app(Engagement::class);
        $user = $this->user();

        return [
            Button::make(__('Править'))->withName('edit')->opens(self::EDIT_MODAL)->icon('pencil')->primary()
                ->permission(Permissions::EDIT)->canSee($canEdit),
            ModalAction::make(__('Новая подстраница'))->withName('create_child')->method('createChild')->icon('file-plus')
                ->permission(Permissions::EDIT)->canSee($canEdit)->fields([
                    Input::make('child_title')->title(__('Заголовок'))->required(),
                    Select::make('child_kind')->title(__('Вид'))->options(PageKind::labels())->default(PageKind::Markdown->value)->required(),
                ]),
            ...$this->reviewActions($page, $canEdit),
            ...$this->templateActions($page->space, $this->canEdit($page->space)),
            ...$this->proposeAction($page, $canEdit),
            ...$this->commentAction($page),
            Button::make($engagement->isFavourite($page, $user) ? __('Убрать из избранного') : __('В избранное'))
                ->withName('favourite')->method('toggleFavourite')->icon('star'),
            Button::make($engagement->isWatching($page, $user) ? __('Не следить') : __('Следить'))
                ->withName('watch')->method('toggleWatch')->icon('eye'),
            DropDown::make(__('Ещё'))->withName('more')->items([
                ModalAction::make(__('Сравнить версии'))->withName('compare')->method('compare')->fields([
                    Select::make('compare_from')->title(__('Старая версия'))->options($this->versionOptions($page))
                        ->default($this->previousNumber($page))->required(),
                    Select::make('compare_to')->title(__('Новая версия'))->options($this->versionOptions($page))
                        ->default($page->currentVersion->number ?? 1)->required(),
                ]),
                ...$this->decideProposalActions($page, $canEdit),
                ...$this->threadActions($page),
                ...$this->restrictionActions($page, $canEdit),
                ...$this->reviewMenuActions($page, $canEdit),
                ModalAction::make(__('Восстановить версию'))->withName('restore_version')->method('restoreVersion')
                    ->permission(Permissions::EDIT)->canSee($canEdit)->fields([
                        Select::make('restore_number')->title(__('Версия'))->options($this->versionOptions($page))->required(),
                        Input::make('restore_message')->title(__('Комментарий')),
                    ]),
                ModalAction::make(__('Переместить'))->withName('move')->method('move')
                    ->permission(Permissions::EDIT)->canSee($canEdit)->fields([
                        Select::make('move_target')->title(__('Куда'))->options($this->targets($page, excludeSubtree: true))->searchable()->required(),
                        Number::make('move_position')->title(__('Позиция среди соседей (пусто — в конец)'))->min(0),
                    ]),
                ModalAction::make(__('Копировать'))->withName('copy')->method('copy')
                    ->permission(Permissions::EDIT)->canSee($canEdit)->fields([
                        Select::make('copy_target')->title(__('Куда'))->options($this->targets($page, excludeSubtree: false))->searchable()->required(),
                        Input::make('copy_title')->title(__('Заголовок копии'))->default(__('Копия: :title', ['title' => $page->title]))->required(),
                        Switcher::make('copy_children')->title(__('Вместе с подстраницами'))->default(true),
                    ]),
                ModalAction::make(__('Метки'))->withName('labels')->method('setLabels')
                    ->permission(Permissions::EDIT)->canSee($canEdit)->fields([
                        TagsInput::make('labels')->title(__('Метки'))->default($engagement->labels($page)),
                    ]),
                ModalAction::make(__('Подсказка для экрана'))->withName('help_key')->method('setHelpKey')
                    ->permission(Permissions::EDIT)->canSee($canEdit)->fields([
                        Input::make('help_key')->title(__('Ключ экрана: r/ключ, screens/ключ, settings/группа или dashboard (пусто, чтобы снять)'))
                            ->default($page->help_key),
                    ]),
                Button::make($page->isArchived() ? __('Вернуть из архива') : __('В архив'))->withName('archive')->method('toggleArchive')
                    ->permission(Permissions::EDIT)->canSee($canEdit),
                Button::make(__('Удалить черновик'))->withName('discard_draft')->method('discardDraft')
                    ->canSee($user !== null && app(PageEditor::class)->draft($page, $user) !== null)
                    ->confirm(__('Удалить ваш черновик этой страницы?')),
                Button::make(__('В корзину'))->withName('trash')->method('trash')->destructive()
                    ->permission(Permissions::EDIT)->canSee($canEdit)
                    ->confirm(__('Переместить страницу и все её подстраницы в корзину?')),
            ]),
        ];
    }

    // Editing -----------------------------------------------------------------

    /**
     * Publishes a new version of the page from the editor.
     *
     * A page that changed meanwhile answers 409 (`edit_conflict`), and the person's work stays as a draft with conflict marks.
     *
     * @input integer $page_id The page.
     * @input string $body The text of the page.
     * @input string ?$edit_title The new title of the page.
     * @input integer ?$base_version_id The version the editor started from, to spot a concurrent edit.
     * @input string ?$message The note of the version.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function publish(array $state): array|JsonResponse
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $editor = app(PageEditor::class);
        $body = self::text($state, 'body');
        $base = Cast::nullableInt($state['base_version_id'] ?? null);

        try {
            $result = $this->attempt(fn () => $editor->publish($page, $body, self::text($state, 'edit_title'), $base, $user, self::text($state, 'message')));
        } catch (ActionFailedException $e) {
            $conflict = $e->getPrevious();
            if (! $conflict instanceof EditConflict) {
                throw $e;
            }
            // Keep the user's work: the draft now holds the merge with
            // conflict markers, based on the current version.
            $editor->saveDraft($page, $user, $conflict->merge->text, self::text($state, 'edit_title'), $conflict->current->id);

            return new JsonResponse(['success' => false, 'payload' => [
                'errorKey' => 'edit_conflict',
                'message' => __('Страницу изменили, пока вы её редактировали. Ваш черновик сохранён с пометками конфликтов — разрешите их и опубликуйте снова.'),
                'conflict' => $conflict->toArray(),
            ]], 409);
        }

        $message = ! $result->created ? __('Изменений нет')
            : ($result->merged ? __('Опубликована версия :number (объединена с чужой правкой)', ['number' => $result->version->number])
                : __('Опубликована версия :number', ['number' => $result->version->number]));

        return ['message' => $message, 'refresh' => true, 'version' => $result->version->number, 'merged' => $result->merged];
    }

    /**
     * Saves the text of the editor as the person's draft of the page.
     *
     * @input integer $page_id The page.
     * @input string $body The text of the page.
     * @input string ?$edit_title The title of the draft.
     * @input integer ?$base_version_id The version the draft is based on.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function saveDraft(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $base = Cast::nullableInt($state['base_version_id'] ?? null);
        $draft = $this->attempt(fn () => app(PageEditor::class)->saveDraft($page, $user, self::text($state, 'body'), self::text($state, 'edit_title'), $base));

        return ['message' => __('Черновик сохранён'), 'draft_saved_at' => self::datetime($draft->updated_at)];
    }

    /**
     * Deletes the person's draft of the page.
     *
     * @input integer $page_id The page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function discardDraft(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->user() ?? throw new ActionFailedException(__('Войдите в панель'));
        app(PageEditor::class)->discardDraft($page, $user);

        return ['message' => __('Черновик удалён'), 'refresh' => true];
    }

    /**
     * Publishes an earlier version again, as a new one.
     *
     * @input integer $page_id The page.
     * @input integer $restore_number The number of the version to bring back.
     * @input string ?$restore_message The note of the new version.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function restoreVersion(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $number = Cast::int($state['restore_number'] ?? 0);
        $version = $this->attempt(fn () => app(PageEditor::class)->restoreVersion($page, $number, $user, self::text($state, 'restore_message')));

        return ['message' => __('Восстановлено как версия :number', ['number' => $version->number]), 'refresh' => true];
    }

    /**
     * Answers with the address of the comparison of two versions, in `redirect_url`.
     *
     * @input integer $page_id The page.
     * @input integer $compare_from The number of the older version.
     * @input integer $compare_to The number of the newer version.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function compare(array $state): array
    {
        $page = $this->pageOf($state);
        $from = Cast::int($state['compare_from'] ?? 0);
        $to = Cast::int($state['compare_to'] ?? 0);

        return ['redirect_url' => $this->urls()->diff($page->space->key, $page->slug, $from, $to)];
    }

    // Tree ----------------------------------------------------------------------

    /**
     * Creates an empty page under this one.
     *
     * @input integer $page_id The page.
     * @input string $child_title The title of the new page.
     * @input string ?$child_kind The kind of the page [markdown, openapi]
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function createChild(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page->space);
        $kind = PageKind::tryFrom(self::text($state, 'child_kind')) ?? PageKind::Markdown;
        $body = $kind === PageKind::OpenApi ? "openapi: 3.0.3\ninfo:\n  title: API\n  version: 1.0.0\npaths: {}\n" : '';
        $child = $this->attempt(fn () => app(PageTree::class)->createPage($page->space, self::text($state, 'child_title'), $body, $kind, $page, $user));

        return ['message' => __('Страница создана'), 'redirect_url' => $this->urls()->page($page->space->key, $child->slug)];
    }

    /**
     * Creates a page under this one from a template. The values of the template's placeholders come as `tpl_{name}`.
     *
     * @input integer $page_id The page.
     * @input integer $template_id The template.
     * @input string ?$template_title The title; empty takes the pattern of the template.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function createFromTemplate(array $state): array
    {
        $page = $this->pageOf($state);

        return $this->createFromTemplateIn($page->space, $page, $state);
    }

    /**
     * Moves the page with its subpages under another page or to the root of a space.
     *
     * @input integer $page_id The page.
     * @input string $move_target Where to: `space:KEY` for the root of a space, `page:ID` under that page.
     * @input integer ?$move_position The place among the new siblings; absent puts it last.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function move(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        [$space, $parent] = $this->target(self::text($state, 'move_target'));
        $this->assertCanEdit($space);
        $position = Cast::nullableInt($state['move_position'] ?? null);
        $moved = $this->attempt(fn () => app(PageTree::class)->move($page, $parent, $space, $position, $user));

        return ['message' => __('Страница перемещена'), 'redirect_url' => $this->urls()->page($space->key, $moved->slug)];
    }

    /**
     * Copies the page under another page or to the root of a space.
     *
     * @input integer $page_id The page.
     * @input string $copy_target Where to: `space:KEY` for the root of a space, `page:ID` under that page.
     * @input string ?$copy_title The title of the copy; empty keeps the original's.
     * @input boolean ?$copy_children Whether the subpages come along (true when absent).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function copy(array $state): array
    {
        $page = $this->pageOf($state);
        [$space, $parent] = $this->target(self::text($state, 'copy_target'));
        $user = $this->assertCanEdit($space);
        $title = self::text($state, 'copy_title');
        $copy = $this->attempt(fn () => app(PageTree::class)->copy($page, $parent, $space, (bool) ($state['copy_children'] ?? true), $user, $title === '' ? null : $title));

        return ['message' => __('Страница скопирована'), 'redirect_url' => $this->urls()->page($space->key, $copy->slug)];
    }

    /**
     * Replaces the labels of the page.
     *
     * @input integer $page_id The page.
     * @input array $labels The labels; a single string with commas is taken as well.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function setLabels(array $state): array
    {
        $page = $this->pageOf($state);
        $this->assertCanEdit($page);
        $labels = $state['labels'] ?? [];
        if (is_string($labels)) {
            $labels = explode(',', $labels);
        }
        app(Engagement::class)->setLabels($page, is_array($labels) ? $labels : []);

        return ['message' => __('Метки сохранены'), 'refresh' => true];
    }

    /**
     * Ties the page to a screen of the panel as its help, or unties it.
     *
     * @input integer $page_id The page.
     * @input string ?$help_key The key of the screen (`r/key`, `screens/key`, `settings/group` or `dashboard`); empty unties.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function setHelpKey(array $state): array
    {
        $page = $this->pageOf($state);
        $this->assertCanEdit($page);
        $key = $this->attempt(fn (): ?string => app(PageHelp::class)->assign($page, self::text($state, 'help_key')));

        return ['message' => $key === null ? __('Подсказка снята') : __('Подсказка сохранена'), 'refresh' => true];
    }

    /**
     * Archives the page, or brings it back from the archive.
     *
     * @input integer $page_id The page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function toggleArchive(array $state): array
    {
        $page = $this->pageOf($state);
        $this->assertCanEdit($page);
        app(PageTree::class)->archive($page, ! $page->isArchived());

        return ['message' => $page->isArchived() ? __('Страница в архиве') : __('Страница возвращена из архива'), 'refresh' => true];
    }

    /**
     * Moves the page and its subpages to the trash, and answers with the address of the space.
     *
     * @input integer $page_id The page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function trash(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $ids = $this->attempt(fn () => app(PageTree::class)->trash($page, $user));

        return [
            'message' => __('В корзину перемещено страниц: :count', ['count' => count($ids)]),
            'redirect_url' => $this->urls()->space($page->space->key),
        ];
    }

    // Personal ----------------------------------------------------------------

    /**
     * Adds the page to the person's favourites, or removes it.
     *
     * @input integer $page_id The page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function toggleFavourite(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->user() ?? throw new ActionFailedException(__('Войдите в панель'));
        $engagement = app(Engagement::class);
        $on = ! $engagement->isFavourite($page, $user);
        $engagement->favourite($page, $user, $on);

        return ['message' => $on ? __('Добавлено в избранное') : __('Убрано из избранного'), 'refresh' => true];
    }

    /**
     * Starts or stops the person's watching of the page.
     *
     * @input integer $page_id The page.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function toggleWatch(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->user() ?? throw new ActionFailedException(__('Войдите в панель'));
        $engagement = app(Engagement::class);
        $on = ! $engagement->isWatching($page, $user);
        $engagement->watch($page, $user, $on);

        return ['message' => $on ? __('Вы следите за страницей') : __('Вы больше не следите за страницей'), 'refresh' => true];
    }

    // Helpers -----------------------------------------------------------------

    /**
     * The page of this screen: from the address (`space`, `slug`) or from the
     * payload of a command method (`page_id`). Read once per request.
     */
    protected function page(): ?Page
    {
        if ($this->resolved) {
            return $this->page;
        }
        $this->resolved = true;

        $id = self::input('page_id');
        if ($id !== null) {
            return $this->page = $this->visiblePage($id);
        }
        $space = $this->visibleSpace(self::queryString('space'));
        $slug = self::queryString('slug');
        if ($space === null) {
            return null;
        }
        $page = $slug === ''
            ? ($space->home_page_id === null ? null : $space->homePage)
            : $space->pages()->where('slug', $slug)->first();
        $page?->setRelation('space', $space);
        // A page under a view restriction the user does not pass does not exist for them.
        if ($page !== null && ! $this->pageAccess()->canView($this->user(), $page)) {
            $page = null;
        }

        return $this->page = $page;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function pageOf(array $state): Page
    {
        $page = $this->visiblePage($state['page_id'] ?? null);
        if ($page === null) {
            throw new ActionFailedException(__('Страница не найдена'));
        }

        return $page;
    }

    /**
     * `space:KEY` — the root of a space; `page:ID` — under that page.
     *
     * @return array{0: Space, 1: Page|null}
     */
    private function target(string $target): array
    {
        [$type, $value] = array_pad(explode(':', $target, 2), 2, '');
        if ($type === 'space') {
            $space = $this->visibleSpace($value);
            if ($space !== null) {
                return [$space, null];
            }
        } elseif ($type === 'page') {
            $parent = $this->visiblePage($value);
            if ($parent !== null) {
                return [$parent->space, $parent];
            }
        }

        throw new ActionFailedException(__('Выберите, куда поместить страницу'));
    }

    /**
     * Destinations for a move or a copy: the roots of the spaces the user may
     * edit, and the pages of the current space.
     *
     * @return array<string, string>
     */
    private function targets(Page $page, bool $excludeSubtree): array
    {
        $user = $this->user();
        $options = [];
        foreach (Space::query()->visibleTo($user)->whereNull('archived_at')->orderBy('key')->get() as $space) {
            if ($this->access()->canEdit($user, $space)) {
                $options['space:'.$space->key] = $space->key.' — '.__('корень пространства');
            }
        }
        $skip = $excludeSubtree ? [$page->id, ...app(PageTree::class)->descendantIds($page)] : [];
        foreach (TreeNode::flatten(app(PageTree::class)->visibleTree($page->space, $user)) as $node) {
            // A skipped page's descendants are in the skip list as well.
            if (! in_array($node->page->id, $skip, true)) {
                $options['page:'.$node->page->id] = $page->space->key.' / '.str_repeat('— ', $node->depth).$node->page->title;
            }
        }

        return $options;
    }

    /**
     * Versions newer than the current one were never published (they wait
     * for approval or were replaced before it): only editors see them.
     *
     * @return list<array{number: int, title: string, author: string|null, message: string, created_at: string|null, published: bool}>
     */
    private function versions(Page $page): array
    {
        $limit = max(1, Cast::config('admin-wiki.panel.versions_limit', 50));
        $current = $page->currentVersion->number ?? 0;
        $versions = PageVersion::query()->where('page_id', $page->id)
            ->when(! $this->mayReadPending($page), static fn ($q) => $q->where('number', '<=', $current))
            ->orderByDesc('number')->limit($limit)
            ->get(['id', 'number', 'title', 'author_id', 'message', 'created_at']);
        $names = app(UserDirectory::class)->names(Cast::strings($versions->pluck('author_id')));

        return array_values($versions->map(static fn (PageVersion $v): array => [
            'number' => $v->number,
            'title' => $v->title,
            'author' => $v->author_id === null ? null : ($names[$v->author_id] ?? $v->author_id),
            'message' => $v->message,
            'created_at' => self::datetime($v->created_at),
            'published' => $v->number <= $current,
        ])->all());
    }

    /** @return array<int, string> */
    private function versionOptions(Page $page): array
    {
        $options = [];
        foreach ($this->versions($page) as $v) {
            $options[$v['number']] = 'v'.$v['number'].' · '.substr((string) $v['created_at'], 0, 10).($v['message'] !== '' ? ' · '.$v['message'] : '');
        }

        return $options;
    }

    private function previousNumber(Page $page): int
    {
        return max(1, ($page->currentVersion->number ?? 1) - 1);
    }

    /**
     * Notes shown above the page when there is something to say: its
     * restrictions.
     *
     * @return list<\Dskripchenko\LaravelAdmin\Layout\Markdown>
     */
    private function notes(Page $page): array
    {
        $out = [];
        foreach ([$this->reviewNote($page), $this->restrictionNote($page)] as $note) {
            if ($note !== '') {
                $out[] = Layout::markdown($note);
            }
        }

        return $out;
    }

    private function breadcrumbs(Page $page): string
    {
        $crumbs = [Markdown::link($page->space->name, $this->urls()->space($page->space->key))];
        foreach (app(PageTree::class)->ancestors($page) as $ancestor) {
            $crumbs[] = Markdown::link($ancestor->title, $this->urls()->page($page->space->key, $ancestor->slug));
        }
        $crumbs[] = '**'.Markdown::escape($page->title).'**';

        return implode(' / ', $crumbs);
    }

    private function childrenList(Page $page): string
    {
        $items = [];
        foreach ($page->children()->visibleTo($this->user())->get() as $child) {
            $items[] = '- '.Markdown::link($child->title, $this->urls()->page($page->space->key, $child->slug));
        }

        return $items === [] ? (string) __('Подстраниц нет.') : implode("\n", $items);
    }

    private function history(Page $page): string
    {
        $rows = ['| '.__('Версия').' | '.__('Дата').' | '.__('Автор').' | '.__('Комментарий').' | |', '|---|---|---|---|---|'];
        foreach ($this->versions($page) as $v) {
            $diff = $v['number'] > 1
                ? Markdown::link((string) __('изменения'), $this->urls()->diff($page->space->key, $page->slug, $v['number'] - 1, $v['number']))
                : '';
            $rows[] = '| v'.$v['number'].($v['published'] ? '' : ' · *'.__('не опубликована').'*').' | '.substr((string) $v['created_at'], 0, 16).' | '.Markdown::cell((string) $v['author'])
                .' | '.Markdown::cell($v['message']).' | '.$diff.' |';
        }

        return implode("\n", $rows);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected static function text(array $state, string $key): string
    {
        return Cast::string($state[$key] ?? '');
    }
}
