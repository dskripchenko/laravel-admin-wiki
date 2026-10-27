# Ограничения страниц

Как в Confluence, страница может указывать, **кто может её просматривать** и
**кто может её править**, поверх того, что ваша [`WikiAccess`](access.md)
разрешает для её пространства.

| | Действует на | Наследуется |
|---|---|---|
| **просмотр** | страницу и всех её потомков | да — при нескольких предках с ограничениями пользователь должен пройти каждое |
| **правка** | только саму страницу | нет |

Ограничение — это список **субъектов**: `user:<id>` и `group:<name>`.
Страница без списка определённого типа по нему не ограничена. Ограничения
только **сужают** доступ: пользователю, указанному в списке, всё равно
нужно, чтобы `WikiAccess` разрешала пространство, и никто — включая
администраторов пространства — не проходит список, в котором его нет.

## Группы

Пакет не знает ваших групп. Подключите `GroupResolver`, чтобы субъекты
`group:<name>` что-то значили:

```php
use Dskripchenko\LaravelAdminWiki\Contracts\GroupResolver;

final class TeamGroups implements GroupResolver
{
    public function groupsOf(Authenticatable $user): array
    {
        return $user->teams()->pluck('slug')->all();   // ['backend', 'security']
    }
}

$this->app->scoped(GroupResolver::class, TeamGroups::class);
```

Реализация по умолчанию (`NoGroups`) не знает ни одной группы: тогда
ограничения называют только пользователей.

## В коде

```php
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;

$restrictions = app(PageRestrictions::class);

$restrictions->set($page, RestrictionType::View, ['group:security', 'user:42'], actor: $user);
$restrictions->set($page, RestrictionType::Edit, ['user:42'], actor: $user);
$restrictions->set($page, RestrictionType::View, []);          // lift

$restrictions->subjects($page, RestrictionType::View);          // ['user:7', 'group:security', 'user:42']
$restrictions->canView($user, $page);
$restrictions->canEdit($user, $page);
$restrictions->hiddenPageIds($user);                           // what Page::visibleTo() leaves out
$restrictions->viewRestrictions($page);                        // [['page_id' => …, 'subjects' => […]], …] nearest first
$restrictions->restricted($space);                             // the restricted pages of a space, for its administrators
```

- Голый id (`42`) означает `user:42`; всё, кроме `user:`/`group:`,
  отбрасывается.
- **Нельзя запереть самого себя:** если действующий пользователь не попадает
  в заданный им список, он добавляется в него. Администраторы пространства
  могут видеть список страниц пространства с ограничениями и снимать
  ограничения, не видя самих страниц.

## Где применяется

Через `Access\PageAccess` и `Page::visibleTo()` — везде, где пакет читает
страницы:

| Место | |
|---|---|
| `Page::query()->visibleTo($user)` | добавляет `id NOT IN (<скрытые страницы>)`; через него проходят избранное, недавно просмотренные, метки и поиск страниц на экранах |
| экраны страницы и diff | скрытая страница «не найдена» |
| дерево пространства, число страниц и корзина, цели перемещения и копирования | `PageTree::visibleTree($space, $user)` исключает скрытые страницы (и их поддеревья) |
| списки дочерних страниц, `{{children}}`, `{{include}}` | скрытые страницы исключаются / «не найдены» |
| правка, предложения, комментарии | `canEdit` добавляет ограничение на правку; для предложений и комментариев нужен просмотр |

Множество скрытых страниц вычисляется один раз на запрос и пользователя:
читаются все ограничения на просмотр (их немного), и их поддеревья обходятся
по уровням (переносимый SQL, без рекурсивных CTE). Перемещения и
восстановления его обновляют.

## Поисковые индексы

Ограничения меняют, кто может найти страницу. Слушайте
`PageRestrictionsChanged` (`page`, `type`, `subjects`, `pageIds` — страница и,
для ограничения на просмотр, все её потомки — `userId`; после фиксации) и
переиндексируйте эти страницы; храните `viewRestrictions($page)` вместе с
документом и фильтруйте по нему при запросе (пользователь должен
соответствовать одному субъекту каждого списка) либо не держите страницы с
ограничениями в индексе. Перемещения тоже меняют унаследованные ограничения:
`PageMoved` уже перечисляет перемещённое поддерево.

## Панель

- **Ещё → Ограничения** на экране страницы (`setRestrictions`;
  `view_subjects`, `edit_subjects`): для редакторов страницы.
- Заметка над страницей говорит, кто может её просматривать (собственные и
  унаследованные ограничения) и кто может её править.
- Вкладка **Ограничения страниц** и действие **Снять ограничения страницы**
  (`liftRestrictions`, `restricted_page`) на экране пространства: для его
  администраторов (`admin.wiki.manage` и `canAdminister`).
