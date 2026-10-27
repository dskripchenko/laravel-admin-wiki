# Контракт доступа

Права панели (`admin.wiki.*`) говорят, какую работу выполняет роль. Какие
пространства пользователь может читать, править и администрировать, решает
ваше приложение через `WikiAccess`:

```php
namespace Dskripchenko\LaravelAdminWiki\Contracts;

interface WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool;

    public function canEdit(?Authenticatable $user, Space|Page $target): bool;

    public function canAdminister(?Authenticatable $user, Space $space): bool;

    /**
     * @param  Builder<Space>  $query
     * @return Builder<Space>
     */
    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder;
}
```

- `canEdit` охватывает создание, правку, публикацию, перемещение,
  копирование, расстановку меток, архивирование, удаление в корзину и
  восстановление страниц. Страница передаётся, когда решение может зависеть
  от неё.
- `canAdminister` охватывает само пространство: название, описание, архив.
- `scopeVisibleSpaces` должен фильтровать **в SQL** (условия where, join,
  подзапросы), а не после загрузки: по нему разбиваются на страницы списки, а
  страницы фильтруются через `whereIn('space_id', <ваш запрос>->select('id'))`.
  Держите его согласованным с `canView`.
- `$user` равен `null` для анонимных вызовов (консольная команда, задача
  очереди).

Где применяется:

| Место | Проверка |
|---|---|
| `Space::query()->visibleTo($user)`, `Page::query()->visibleTo($user)` | `scopeVisibleSpaces` |
| список пространств (ресурс) | поиск, чтение, изменение и удаление видят только видимые пространства; изменение требует `canAdminister` |
| экраны пространства, страницы и diff | страница или пространство «не найдены», если не видимы |
| каждый изменяющий метод экрана | `admin.wiki.edit` (или `.manage`) **и** `canEdit` / `canAdminister` |
| `{{include}}`, `{{children:…}}` | `canView` пространства страницы, на которую ссылаются, для читателя |
| избранное, недавно просмотренные | только видимые страницы |
| каждый поиск страницы, дерево, списки дочерних, макросы | дополнительно [ограничения](restrictions.md) страницы |

## Предложения и комментарии

Чтобы предложить правку ([предложения правок](proposals.md)) и
комментировать ([встроенные комментарии](comments.md)), нужен вошедший
пользователь, который может видеть страницу. По умолчанию больше ничего не
требуется. Чтобы сузить это, реализуйте необязательный `ContributionAccess`
в том же классе, что и `WikiAccess`:

```php
namespace Dskripchenko\LaravelAdminWiki\Contracts;

interface ContributionAccess
{
    public function canPropose(?Authenticatable $user, Page $page): bool;

    public function canComment(?Authenticatable $user, Page $page): bool;
}
```

Пакет всё равно сначала проверяет просмотр, поэтому эти методы могут только
сужать доступ. `PermissiveAccess` реализует его как «любой вошедший
пользователь».

## Путь доступа к страницам

О странице пакет спрашивает один класс — `Access\PageAccess`: сначала вашу
`WikiAccess` для пространства, затем собственные, более узкие правила —
[ограничения](restrictions.md) страницы и `ContributionAccess`. Используйте
его в своём коде, когда показываете страницы вики:

```php
app(PageAccess::class)->canView($user, $page);
app(PageAccess::class)->canEdit($user, $page);
app(PageAccess::class)->canPropose($user, $page);
app(PageAccess::class)->canComment($user, $page);
```

## Подключение своей реализации

```php
// config/admin-wiki.php
'access' => App\Wiki\ProjectAccess::class,
```

или в сервис-провайдере (`scoped` держит экземпляр на запрос под Octane):

```php
$this->app->scoped(WikiAccess::class, App\Wiki\ProjectAccess::class);
```

Не храните в реализации состояние между запросами.

## По умолчанию

`PermissiveAccess` позволяет всем читать любое пространство, а любому
вошедшему пользователю — править и администрировать любое пространство. Это
подходит одной команде или отдельной установке; права панели при этом
по-прежнему действуют.

## Пример

Личные пространства видны только владельцу, глобальные доступны только для
чтения, проектные — по членству в проекте:

```php
final class ProjectAccess implements WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool
    {
        return $this->scopeVisibleSpaces(Space::query()->whereKey($space->id), $user)->exists();
    }

    public function canEdit(?Authenticatable $user, Space|Page $target): bool
    {
        $space = $target instanceof Page ? $target->space : $target;

        return $user !== null && $space->type !== SpaceType::Global && $this->canView($user, $space);
    }

    public function canAdminister(?Authenticatable $user, Space $space): bool
    {
        return $user !== null && $space->owner_id === (string) $user->getAuthIdentifier();
    }

    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder
    {
        $id = $user === null ? null : (string) $user->getAuthIdentifier();

        return $query->where(fn (Builder $q) => $q
            ->whereIn('type', ['global', 'team'])
            ->orWhere(fn (Builder $q) => $q->where('type', 'personal')->where('owner_id', $id))
            ->orWhere(fn (Builder $q) => $q->where('type', 'project')
                ->whereIn('key', ProjectMember::query()->where('user_id', $id)->select('project_key'))));
    }
}
```
