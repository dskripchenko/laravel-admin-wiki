<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Resources;

use Dskripchenko\LaravelAdmin\Field\Input;
use Dskripchenko\LaravelAdmin\Field\Markdown as MarkdownField;
use Dskripchenko\LaravelAdmin\Field\Select;
use Dskripchenko\LaravelAdmin\Field\Textarea;
use Dskripchenko\LaravelAdmin\Permission\PermissionCheck;
use Dskripchenko\LaravelAdmin\Resource\Resource;
use Dskripchenko\LaravelAdmin\Table\TableColumn;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\PageTemplate;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Panel\Support\Actor;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageTemplates;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Page templates: global ones and those of the spaces the user may see.
 * Saving a space's template needs canAdminister() of that space; a global
 * template needs `admin.wiki.manage`.
 *
 * Permissions: admin.wiki.templates.{view,create,update,delete}.
 */
class TemplateResource extends Resource
{
    public static string $model = PageTemplate::class;

    public static string $icon = 'file-text';

    public static ?string $group = 'Вики';

    public static function slug(): string
    {
        return 'wiki-templates';
    }

    public static function permission(): string
    {
        return Permissions::TEMPLATES;
    }

    public static function label(): string
    {
        return __('Шаблоны страниц');
    }

    public static function singularLabel(): string
    {
        return __('шаблон');
    }

    public function fields(): array
    {
        return [
            Input::make('name')->title(__('Название'))->required()->rules(['required', 'string', 'max:255']),
            Select::make('space_id')->title(__('Пространство (пусто — для всех)'))->options($this->spaceOptions())->searchable(),
            Select::make('kind')->title(__('Вид'))->options(PageKind::labels())->default(PageKind::Markdown->value)->required()
                ->rules(['required', 'in:'.implode(',', array_keys(PageKind::labels()))]),
            Input::make('title')->title(__('Заголовок новой страницы'))->default('{{title}}')->rules(['nullable', 'string', 'max:255']),
            Textarea::make('description')->title(__('Описание'))->rules(['nullable', 'string', 'max:2000']),
            MarkdownField::make('body')->title(__('Текст: {{ имя }} или {{ имя | Подпись }} — поля формы'))->height('420px')->rules(['nullable', 'string']),
        ];
    }

    public function columns(): array
    {
        return [
            TableColumn::make('name')->label(__('Название'))->sort()->search(),
            TableColumn::make('space_key')->label(__('Пространство')),
            TableColumn::make('kind')->label(__('Вид'))->asBadge([], PageKind::labels()),
            TableColumn::make('updated_at')->label(__('Изменено'))->sort()->asDateTime(),
        ];
    }

    public function transformRecord(Model $record): array
    {
        $row = parent::transformRecord($record);
        /** @var PageTemplate $record */
        $row['space_key'] = $record->space_id === null ? __('все') : ($record->space->key ?? '');

        return $row;
    }

    public function with(): array
    {
        return ['space'];
    }

    public function recordTitle(Model $row): string
    {
        return Cast::string($row->getAttribute('name'));
    }

    /** @return Builder<PageTemplate> */
    public function indexQuery(): Builder
    {
        return $this->modelQuery()->orderBy('name');
    }

    /** @return Builder<PageTemplate> */
    public function modelQuery(): Builder
    {
        /** @var Builder<PageTemplate> $query */
        $query = parent::modelQuery();
        $visible = Space::query()->visibleTo(Actor::user())->select('id');

        return $query->where(static fn (Builder $q) => $q->whereNull('space_id')->orWhereIn('space_id', $visible));
    }

    public function fillModel(Model $model, array $data): void
    {
        /** @var PageTemplate $model */
        $user = Actor::user();
        $this->assertMayManage($model->exists ? $model->space_id : null, $user);
        $spaceId = Cast::nullableInt($data['space_id'] ?? null);
        $this->assertMayManage($spaceId, $user);

        try {
            $checked = PageTemplates::validated(
                Cast::string($data['name'] ?? ''),
                Cast::string($data['body'] ?? ''),
                Cast::string($data['title'] ?? ''),
            );
        } catch (WikiException $e) {
            throw ValidationException::withMessages(['name' => $e->translated()]);
        }
        $description = trim(Cast::string($data['description'] ?? ''));
        $model->forceFill([
            ...$checked,
            'space_id' => $spaceId,
            'kind' => PageKind::tryFrom(Cast::string($data['kind'] ?? '')) ?? PageKind::Markdown,
            'description' => $description === '' ? null : $description,
        ]);
        if (! $model->exists) {
            $model->forceFill(['created_by' => UserKey::of($user)]);
        }
    }

    private function assertMayManage(?int $spaceId, mixed $user): void
    {
        if ($spaceId === null) {
            if (! PermissionCheck::allows(Permissions::MANAGE)) {
                throw new HttpException(403, (string) __('Шаблоны для всех пространств меняет управляющий вики'));
            }

            return;
        }
        $space = Space::query()->visibleTo(Actor::user())->find($spaceId);
        if ($space === null || ! app(WikiAccess::class)->canAdminister(Actor::user(), $space)) {
            throw new HttpException(403, (string) __('Нет права на управление пространством'));
        }
    }

    /**
     * @return array<int, string>
     */
    private function spaceOptions(): array
    {
        $options = [];
        foreach (Space::query()->visibleTo(Actor::user())->orderBy('key')->get() as $space) {
            $options[$space->id] = $space->key.' — '.$space->name;
        }

        return $options;
    }
}
