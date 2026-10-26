<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Resources;

use Dskripchenko\LaravelAdmin\Field\Input;
use Dskripchenko\LaravelAdmin\Field\Number;
use Dskripchenko\LaravelAdmin\Field\Select;
use Dskripchenko\LaravelAdmin\Field\Switcher;
use Dskripchenko\LaravelAdmin\Field\Textarea;
use Dskripchenko\LaravelAdmin\Filter\OptionsFilter;
use Dskripchenko\LaravelAdmin\Resource\Resource;
use Dskripchenko\LaravelAdmin\Table\TableColumn;
use Dskripchenko\LaravelAdminWiki\Contracts\PageUrlGenerator;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Enums\ReviewRule;
use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Panel\Support\Actor;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Dskripchenko\LaravelAdminWiki\Services\PageTree;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The list of spaces. Every query goes through WikiAccess, so a user only
 * lists, opens and changes the spaces they may see; a change also needs
 * canAdminister(). A row opens the space screen.
 *
 * Permissions: admin.wiki.spaces.{view,create,update,delete}.
 */
class SpaceResource extends Resource
{
    public static string $model = Space::class;

    public static string $icon = 'library';

    public static ?string $group = 'Вики';

    public static function slug(): string
    {
        return 'wiki-spaces';
    }

    public static function permission(): string
    {
        return Permissions::SPACES;
    }

    public static function label(): string
    {
        return __('Пространства');
    }

    public static function singularLabel(): string
    {
        return __('пространство');
    }

    public function fields(): array
    {
        return [
            Input::make('key')->title(__('Ключ'))->required()->onUpdate(false)
                ->rules(['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9]{0,31}$/'])
                ->placeholder('DOCS'),
            Input::make('name')->title(__('Название'))->required()->rules(['required', 'string', 'max:255']),
            Select::make('type')->title(__('Тип'))->options(SpaceType::labels())->default(SpaceType::Team->value)->required()
                ->rules(['required', 'in:'.implode(',', array_keys(SpaceType::labels()))]),
            Textarea::make('description')->title(__('Описание (Markdown)'))->rules(['nullable', 'string', 'max:10000']),
            Switcher::make('review_required')->title(__('Правки публикуются после согласования'))->default(false),
            Select::make('review_rule')->title(__('Нужно одобрение'))->options(ReviewRule::labels())->default(ReviewRule::All->value)
                ->rules(['nullable', 'in:'.implode(',', array_keys(ReviewRule::labels()))]),
            Number::make('freshness_days')->title(__('Срок актуальности, дней (пусто — без срока)'))->min(1)
                ->rules(['nullable', 'integer', 'min:1', 'max:3650']),
        ];
    }

    public function columns(): array
    {
        return [
            TableColumn::make('key')->label(__('Ключ'))->sort()->search()
                ->asLink(str_replace('__KEY__', '{key}', app(PageUrlGenerator::class)->space('__KEY__'))),
            TableColumn::make('name')->label(__('Название'))->sort()->search(),
            TableColumn::make('type')->label(__('Тип'))->sort()->asBadge([], SpaceType::labels()),
            TableColumn::make('archived_at')->label(__('В архиве'))->asDateTime(),
            TableColumn::make('updated_at')->label(__('Изменено'))->sort()->asDateTime(),
        ];
    }

    public function filters(): array
    {
        return [
            OptionsFilter::for('type')->label(__('Тип'))->options(SpaceType::labels()),
        ];
    }

    public function recordTitle(Model $row): string
    {
        return Cast::string($row->getAttribute('key')).' · '.Cast::string($row->getAttribute('name'));
    }

    /** @return Builder<Space> */
    public function indexQuery(): Builder
    {
        return $this->modelQuery()->orderBy('key');
    }

    /** @return Builder<Space> */
    public function modelQuery(): Builder
    {
        /** @var Builder<Space> $query */
        $query = parent::modelQuery();

        return app(WikiAccess::class)->scopeVisibleSpaces($query, Actor::user());
    }

    public function fillModel(Model $model, array $data): void
    {
        /** @var Space $model */
        $user = Actor::user();
        if ($model->exists) {
            if (! app(WikiAccess::class)->canAdminister($user, $model)) {
                throw new HttpException(403, (string) __('Нет права на управление пространством'));
            }
            unset($data['key']);
        } else {
            try {
                $data['key'] = PageTree::spaceKey(is_string($data['key'] ?? null) ? $data['key'] : '');
            } catch (WikiException $e) {
                throw ValidationException::withMessages(['key' => $e->translated()]);
            }
            if (Space::withTrashed()->where('key', $data['key'])->exists()) {
                throw ValidationException::withMessages(['key' => (string) __('Пространство с ключом :key уже есть', ['key' => $data['key']])]);
            }
            $data['owner_id'] = UserKey::of($user);
        }

        if (array_key_exists('review_required', $data)) {
            $data['review_required'] = filter_var($data['review_required'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('review_rule', $data)) {
            $data['review_rule'] = ReviewRule::tryFrom(Cast::string($data['review_rule'])) ?? ReviewRule::All;
        }
        if (array_key_exists('freshness_days', $data)) {
            $days = Cast::nullableInt($data['freshness_days']);
            $data['freshness_days'] = $days !== null && $days > 0 ? $days : null;
        }

        $model->forceFill(array_intersect_key($data, array_flip(['key', 'name', 'type', 'description', 'owner_id', 'review_required', 'review_rule', 'freshness_days'])));
    }
}
