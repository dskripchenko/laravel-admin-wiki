# dskripchenko/laravel-admin-wiki

A Confluence-like wiki inside a [`dskripchenko/laravel-admin`](https://github.com/dskripchenko/laravel-admin)
panel: spaces and page trees, Markdown and OpenAPI pages, immutable
versions with diffs, drafts, three-way merge of concurrent edits, macros,
labels, favourites and watches — with access decided by your application.

Pages are stored as Markdown, not HTML, so they stay readable for people,
search, git and language models.

## Install

```bash
composer require dskripchenko/laravel-admin-wiki
php artisan migrate
```

The service provider registers itself and adds the plugin to the panel.
Grant the permissions below to the roles that need them, and bind your own
[access rules](docs/en/access.md) — by default every signed-in user may see
and edit every space.

## What you get

| Where | What |
|---|---|
| **Wiki** (`/screens/wiki`) | the spaces you may see, your favourites and recently viewed pages |
| **Wiki → Spaces** | the space list: create, rename, describe |
| **Space** (`/screens/wiki-space?space=KEY`) | the page tree, the trash; new page, restore from trash, watch, archive |
| **Page** (`/screens/wiki-page?space=KEY&slug=…`) | breadcrumbs, the rendered page with its table of contents, child pages, history; edit, save a draft, publish, compare, restore a version, move, copy, labels, favourite, watch, archive, trash |
| **Diff** (`/screens/wiki-diff?space=KEY&slug=…&from=1&to=2`) | the changes between two versions |

## Permissions

| Key | Allows |
|---|---|
| `admin.wiki.view` | the wiki screens |
| `admin.wiki.edit` | create, edit, publish, move, copy, label, archive, trash and restore pages |
| `admin.wiki.manage` | archive spaces |
| `admin.wiki.spaces.view` / `.create` / `.update` / `.delete` | the space list |
| `admin.wiki.templates.view` / `.create` / `.update` / `.delete` | page templates |

The panel permissions say what kind of work a role does; your `WikiAccess`
says where — per space, in SQL.

## In code

```php
use Dskripchenko\LaravelAdminWiki\Services\PageTree;
use Dskripchenko\LaravelAdminWiki\Services\PageEditor;

$space = app(PageTree::class)->createSpace('DOCS', 'Documentation');
$page = app(PageTree::class)->createPage($space, 'Getting started', "# Hello\n\n{{children}}", user: $user);

$result = app(PageEditor::class)->publish($page, $newBody, baseVersionId: $versionTheEditStartedFrom, user: $user, message: 'Typos');
```

## Documentation

- [Getting started](docs/en/getting-started.md)
- [Concepts: spaces, pages, versions, drafts, merge](docs/en/concepts.md)
- [Macros](docs/en/macros.md)
- [Access contract](docs/en/access.md)
- [Panel screens](docs/en/panel.md)
- [Events](docs/en/events.md)
- [Roadmap](docs/en/roadmap.md)

## Requirements

PHP 8.2–8.5, Laravel 11, 12 or 13, `dskripchenko/laravel-admin` ^1.61. No
other runtime dependencies; `symfony/yaml`, when present, is used for full
YAML validation of OpenAPI pages.

## License

MIT — see [LICENSE](LICENSE).
