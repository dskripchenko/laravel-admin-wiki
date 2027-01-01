<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns;

use Dskripchenko\LaravelAdmin\Action\Action;
use Dskripchenko\LaravelAdmin\Action\ModalAction;
use Dskripchenko\LaravelAdmin\Field\TagsInput;
use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;

/**
 * Page restrictions on the page screen: a note when the page is
 * restricted and the "Restrictions" dialog for editors.
 */
trait HandlesRestrictions
{
    /**
     * @return array{view: list<string>, edit: list<string>, inherited: list<array{page_id: int, subjects: list<string>}>}
     */
    protected function restrictionState(Page $page): array
    {
        $restrictions = app(PageRestrictions::class);
        $inherited = array_values(array_filter($restrictions->viewRestrictions($page), static fn (array $r): bool => $r['page_id'] !== $page->id));

        return [
            'view' => $restrictions->subjects($page, RestrictionType::View),
            'edit' => $restrictions->subjects($page, RestrictionType::Edit),
            'inherited' => $inherited,
        ];
    }

    /**
     * A one-paragraph note on who may see and change the page; empty when
     * it is not restricted.
     */
    protected function restrictionNote(Page $page): string
    {
        $state = $this->restrictionState($page);
        $lines = [];
        if ($state['view'] !== []) {
            $lines[] = __('Просмотр ограничен: :subjects', ['subjects' => $this->subjectNames($state['view'])]);
        }
        foreach ($state['inherited'] as $restriction) {
            $title = Page::withTrashed()->whereKey($restriction['page_id'])->value('title');
            $lines[] = __('Просмотр ограничен родительской страницей «:title»: :subjects', [
                'title' => Markdown::escape(is_string($title) ? $title : '#'.$restriction['page_id']),
                'subjects' => $this->subjectNames($restriction['subjects']),
            ]);
        }
        if ($state['edit'] !== []) {
            $lines[] = __('Правка ограничена: :subjects', ['subjects' => $this->subjectNames($state['edit'])]);
        }

        return $lines === [] ? '' : '*'.implode(' · ', $lines).'*';
    }

    /**
     * @return list<Action>
     */
    protected function restrictionActions(Page $page, bool $canEdit): array
    {
        $restrictions = app(PageRestrictions::class);

        return [
            ModalAction::make(__('Ограничения'))->withName('restrictions')->method('setRestrictions')
                ->permission(Permissions::EDIT)->canSee($canEdit)->fields([
                    TagsInput::make('view_subjects')->title(__('Кто может просматривать (пусто — все, кому видно пространство)'))
                        ->default($restrictions->subjects($page, RestrictionType::View)),
                    TagsInput::make('edit_subjects')->title(__('Кто может править (пусто — все редакторы пространства)'))
                        ->default($restrictions->subjects($page, RestrictionType::Edit)),
                ]),
        ];
    }

    /**
     * Sets who may see the page and who may edit it. An empty list lifts the restriction.
     *
     * @input integer $page_id The page.
     * @input array ?$view_subjects Who may see the page: `user:ID` or `group:NAME`; a single string with commas is taken as well.
     * @input array ?$edit_subjects Who may edit the page, in the same form.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function setRestrictions(array $state): array
    {
        $page = $this->pageOf($state);
        $user = $this->assertCanEdit($page);
        $restrictions = app(PageRestrictions::class);
        $view = $this->attempt(fn () => $restrictions->set($page, RestrictionType::View, self::subjectList($state['view_subjects'] ?? []), $user));
        $edit = $this->attempt(fn () => $restrictions->set($page, RestrictionType::Edit, self::subjectList($state['edit_subjects'] ?? []), $user));

        return [
            'message' => $view === [] && $edit === [] ? __('Ограничения сняты') : __('Ограничения сохранены'),
            'refresh' => true,
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function subjectList(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        return is_array($value) ? array_values($value) : [];
    }

    /**
     * @param  list<string>  $subjects
     */
    private function subjectNames(array $subjects): string
    {
        $ids = [];
        foreach ($subjects as $subject) {
            if (str_starts_with($subject, 'user:')) {
                $ids[] = substr($subject, 5);
            }
        }
        $names = $ids === [] ? [] : app(UserDirectory::class)->names($ids);
        $out = [];
        foreach ($subjects as $subject) {
            $out[] = str_starts_with($subject, 'user:')
                ? Markdown::escape($names[substr($subject, 5)] ?? $subject)
                : Markdown::escape($subject);
        }

        return implode(', ', $out);
    }
}
