# Шаблоны страниц

Шаблон — это шаблон заголовка и текст с `{{ placeholders }}`, либо
**глобальный** (для всех пространств), либо **одного пространства**. При
создании страницы из шаблона значения подстановок запрашиваются в небольшой
форме.

```markdown
# {{ customer | Customer name }} — {{title}}

Date: {{date}} · Facilitator: {{user}}

{{toc}}

## Decisions
{{ decisions | What was decided }}
```

- `{{ name }}` — поле формы с подписью `name`;
  `{{ name | Label }}` — с подписью `Label`. Имя — буква или `_`, затем
  буквы, цифры и `_`; одно и то же имя может встречаться много раз.
- **Заполняются без формы:** `{{title}}` (заголовок новой страницы),
  `{{date}}` (`Y-m-d`), `{{time}}` (`H:i`), `{{user}}` (имя создателя) и
  `{{space}}` (ключ пространства).
- **Макросы — не подстановки:** имена, зарегистрированные в реестре
  макросов (`{{toc}}`, `{{children}}`, ваши собственные), остаются в тексте
  для рендерера.
- Пустая подстановка превращается в пустой текст; значения вставляются как
  есть (Markdown).
- **Шаблон заголовка** (`title`, по умолчанию `{{title}}`) используется,
  когда пользователь оставляет заголовок пустым; если и он даёт пустую
  строку, заголовком становится название шаблона.
- OpenAPI-шаблон проверяется после заполнения, как любая страница.

## В коде

```php
use Dskripchenko\LaravelAdminWiki\Services\PageTemplates;

$templates = app(PageTemplates::class);

$template = $templates->create($space /* null: global */, 'Meeting notes', $body, title: 'Meeting {{date}}');
$templates->available($space);       // global + the space's own, by name
$templates->placeholders($template); // [['name' => 'customer', 'label' => 'Customer name'], …]
$templates->fill($template, ['customer' => 'ACME'], title: null, space: $space, user: $user);   // ['title' => …, 'body' => …]
$page = $templates->createPage($template, $space, ['customer' => 'ACME'], parent: $parentPage, user: $user);
```

В сообщении первой версии указывается шаблон.

`PageTemplate` (`wiki_templates`): `space_id` (null — глобальный), `name`,
`description`, `kind`, `title`, `body`, `created_by`.

## Панель

- **Вики → Шаблоны страниц** (ресурс `wiki-templates`, права
  `admin.wiki.templates.{view,create,update,delete}`): глобальные шаблоны и
  шаблоны видимых пространств. Для сохранения шаблона пространства нужен
  `canAdminister` этого пространства; для глобального — `admin.wiki.manage`.
  Удаление регулируется только `admin.wiki.templates.delete`.
- **Из шаблона** на экране пространства (с выбором родителя) и на экране
  страницы (новая страница создаётся под ней): по диалогу на каждый
  доступный шаблон — заголовок и подстановки. Метод `createFromTemplate`
  (`template_id`, `template_title`, `template_parent`, `tpl_<name>`).
