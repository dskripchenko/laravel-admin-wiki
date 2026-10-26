<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens\Concerns;

use Dskripchenko\LaravelAdmin\Action\Action;
use Dskripchenko\LaravelAdmin\Action\DropDown;
use Dskripchenko\LaravelAdmin\Action\ModalAction;
use Dskripchenko\LaravelAdmin\Field\Field;
use Dskripchenko\LaravelAdmin\Field\Hidden;
use Dskripchenko\LaravelAdmin\Field\Input;
use Dskripchenko\LaravelAdmin\Field\Select;
use Dskripchenko\LaravelAdmin\Resource\ActionFailedException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageTemplate;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageTemplates;
use Dskripchenko\LaravelAdminWiki\Support\Cast;

/**
 * "New from template": a menu with one dialog per template of the space,
 * asking for the title and the template's placeholders.
 */
trait HandlesTemplates
{
    /** Templates offered in the menu at most. */
    private static int $templateMenuLimit = 30;

    /**
     * @param  array<int, string>|null  $parents  parent choices (the space screen); null: under `$parent`
     * @return list<Action>
     */
    protected function templateActions(Space $space, bool $canEdit, ?array $parents = null): array
    {
        if (! $canEdit) {
            return [];
        }
        $service = app(PageTemplates::class);
        $items = [];
        foreach (array_slice($service->available($space), 0, self::$templateMenuLimit) as $template) {
            /** @var list<Field> $fields */
            $fields = [
                Hidden::make('template_id')->default($template->id),
                Input::make('template_title')->title(__('Заголовок (пусто — по шаблону: :pattern)', ['pattern' => $template->title])),
            ];
            if ($parents !== null) {
                $fields[] = Select::make('template_parent')->title(__('Родитель (пусто — корень)'))->options($parents)->searchable();
            }
            foreach ($service->placeholders($template) as $placeholder) {
                $fields[] = Input::make('tpl_'.$placeholder['name'])->title($placeholder['label']);
            }
            $items[] = ModalAction::make($template->name)->withName('template_'.$template->id)->method('createFromTemplate')
                ->permission(Permissions::EDIT)->modalTitle(__('Новая страница из шаблона «:name»', ['name' => $template->name]))
                ->fields($fields);
        }

        return $items === [] ? [] : [DropDown::make(__('Из шаблона'))->withName('from_template')->icon('file-text')->items($items)];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function createFromTemplateIn(Space $space, ?Page $parent, array $state): array
    {
        $user = $this->assertCanEdit($space);
        $id = Cast::nullableInt($state['template_id'] ?? null);
        $template = null;
        foreach (app(PageTemplates::class)->available($space) as $candidate) {
            if ($candidate->id === $id) {
                $template = $candidate;
            }
        }
        if (! $template instanceof PageTemplate) {
            throw new ActionFailedException(__('Шаблон не найден'));
        }
        $values = [];
        foreach ($state as $key => $value) {
            if (str_starts_with((string) $key, 'tpl_')) {
                $values[substr((string) $key, 4)] = $value;
            }
        }
        $page = $this->attempt(fn () => app(PageTemplates::class)->createPage($template, $space, $values, Cast::string($state['template_title'] ?? ''), $parent, $user));

        return ['message' => __('Страница создана'), 'redirect_url' => $this->urls()->page($space->key, $page->slug)];
    }
}
