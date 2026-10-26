# Page templates

A template is a title pattern and a body with `{{ placeholders }}`, either
**global** (for every space) or **of one space**. Creating a page from it
asks for the placeholders in a small form.

```markdown
# {{ customer | Customer name }} — {{title}}

Date: {{date}} · Facilitator: {{user}}

{{toc}}

## Decisions
{{ decisions | What was decided }}
```

- `{{ name }}` — a form field labelled `name`;
  `{{ name | Label }}` — labelled `Label`. A name is a letter or `_`, then
  letters, digits and `_`; the same name may appear many times.
- **Filled without a form:** `{{title}}` (the new page's title), `{{date}}`
  (`Y-m-d`), `{{time}}` (`H:i`), `{{user}}` (the creator's name) and
  `{{space}}` (the space key).
- **Macros are not placeholders:** names registered in the macro registry
  (`{{toc}}`, `{{children}}`, your own) stay in the body for the renderer.
- A placeholder left empty becomes empty text; values are inserted as they
  are (Markdown).
- The **title pattern** (`title`, default `{{title}}`) is used when the
  user leaves the title empty; when it comes out empty too, the template's
  name is the title.
- An OpenAPI template is validated after filling, like any page.

## In code

```php
use Dskripchenko\LaravelAdminWiki\Services\PageTemplates;

$templates = app(PageTemplates::class);

$template = $templates->create($space /* null: global */, 'Meeting notes', $body, title: 'Meeting {{date}}');
$templates->available($space);       // global + the space's own, by name
$templates->placeholders($template); // [['name' => 'customer', 'label' => 'Customer name'], …]
$templates->fill($template, ['customer' => 'ACME'], title: null, space: $space, user: $user);   // ['title' => …, 'body' => …]
$page = $templates->createPage($template, $space, ['customer' => 'ACME'], parent: $parentPage, user: $user);
```

The first version's message names the template.

`PageTemplate` (`wiki_templates`): `space_id` (null: global), `name`,
`description`, `kind`, `title`, `body`, `created_by`.

## Panel

- **Wiki → Page templates** (resource `wiki-templates`, permissions
  `admin.wiki.templates.{view,create,update,delete}`): global templates and
  those of the visible spaces. Saving a space's template needs
  `canAdminister` of that space; a global one needs `admin.wiki.manage`.
  Deleting is governed by `admin.wiki.templates.delete` alone.
- **From a template** on the space screen (with a parent choice) and on the
  page screen (the new page goes under it): one dialog per available
  template — title and placeholders. Method `createFromTemplate`
  (`template_id`, `template_title`, `template_parent`, `tpl_<name>`).
