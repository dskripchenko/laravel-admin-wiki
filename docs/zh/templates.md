# 页面模板

模板由一个标题模式和一个带 `{{ placeholders }}` 的正文组成，可以是**全局**的（适用于所有空间），
也可以**属于某个空间**。基于模板创建页面时，会通过一个小表单询问各个占位符的值。

```markdown
# {{ customer | Customer name }} — {{title}}

Date: {{date}} · Facilitator: {{user}}

{{toc}}

## Decisions
{{ decisions | What was decided }}
```

- `{{ name }}`——标签为 `name` 的表单字段；`{{ name | Label }}`——标签为 `Label`。
  名称以字母或 `_` 开头，后接字母、数字和 `_`；同一名称可以出现多次。
- **无需表单即可填充：**`{{title}}`（新页面的标题）、`{{date}}`（`Y-m-d`）、
  `{{time}}`（`H:i`）、`{{user}}`（创建者的名称）和 `{{space}}`（空间键）。
- **宏不是占位符：**在宏注册表中注册的名称（`{{toc}}`、`{{children}}`、你自己的宏）
  会保留在正文中，交给渲染器处理。
- 留空的占位符变为空文本；值按原样（Markdown）插入。
- 当用户没有填写标题时，使用**标题模式**（`title`，默认为 `{{title}}`）；如果结果仍为空，
  则以模板名称作为标题。
- OpenAPI 模板在填充后会像任何页面一样进行校验。

## 在代码中使用

```php
use Dskripchenko\LaravelAdminWiki\Services\PageTemplates;

$templates = app(PageTemplates::class);

$template = $templates->create($space /* null: global */, 'Meeting notes', $body, title: 'Meeting {{date}}');
$templates->available($space);       // global + the space's own, by name
$templates->placeholders($template); // [['name' => 'customer', 'label' => 'Customer name'], …]
$templates->fill($template, ['customer' => 'ACME'], title: null, space: $space, user: $user);   // ['title' => …, 'body' => …]
$page = $templates->createPage($template, $space, ['customer' => 'ACME'], parent: $parentPage, user: $user);
```

第一个版本的提交说明中会注明所用的模板。

`PageTemplate`（`wiki_templates`）：`space_id`（null 表示全局）、`name`、
`description`、`kind`、`title`、`body`、`created_by`。

## 面板

- **Wiki → Page templates**（resource `wiki-templates`，权限
  `admin.wiki.templates.{view,create,update,delete}`）：全局模板以及可见空间的模板。
  保存某个空间的模板需要该空间的 `canAdminister`；保存全局模板需要 `admin.wiki.manage`。
  删除仅受 `admin.wiki.templates.delete` 控制。
- 空间界面上的 **From a template**（可选择父页面）以及页面界面上的同名操作（新页面创建在其下）：
  每个可用模板对应一个对话框——标题和占位符。方法为 `createFromTemplate`
  （`template_id`、`template_title`、`template_parent`、`tpl_<name>`）。
