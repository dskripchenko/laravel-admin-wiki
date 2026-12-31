# dskripchenko/laravel-admin-wiki

A Confluence-like wiki inside a [`dskripchenko/laravel-admin`](https://github.com/dskripchenko/laravel-admin)
panel: spaces and page trees, Markdown and OpenAPI pages, immutable
versions with diffs, drafts, three-way merge of concurrent edits, macros,
labels, favourites and watches; change proposals from readers, language
models and git; inline comments anchored to quotes; page restrictions;
templates; review and freshness; export to and import from Markdown files;
search in the ⌘K palette and pages as help for panel screens — with access
decided by your application.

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
and edit every space. Schedule `php artisan wiki:mark-outdated` daily if you
use [freshness periods](docs/en/review.md#freshness).

## What you get

| Where | What |
|---|---|
| **Wiki** (`/screens/wiki`) | the spaces you may see, your favourites and recently viewed pages |
| **Wiki → Spaces** | the space list: create, rename, describe |
| **Space** (`/screens/wiki-space?space=KEY`) | the page tree, the trash; new page, restore from trash, watch, archive |
| **Page** (`/screens/wiki-page?space=KEY&slug=…`) | breadcrumbs, the rendered page with its table of contents, child pages, history, comments, proposals, review; edit, save a draft, publish, compare, restore a version, move, copy, labels, favourite, watch, archive, trash; suggest an edit, comment, restrict, send for review, approve, new page from a template |
| **Wiki → Page templates** | global and per-space templates with `{{ placeholders }}` |
| **Diff** (`/screens/wiki-diff?space=KEY&slug=…&from=1&to=2`) | the changes between two versions |
| **⌘K palette** | the group "Wiki": pages by title, then by text, only those the person may see |
| **Page → More → Help for a screen** | the key of the panel screen a page explains; `PageHelp` serves the card of a key and, for answers, excerpts of pages |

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
- [Search and help for screens](docs/en/help.md)
- [Change proposals](docs/en/proposals.md)
- [Inline comments](docs/en/comments.md)
- [Page restrictions](docs/en/restrictions.md)
- [Templates](docs/en/templates.md)
- [Review and freshness](docs/en/review.md)
- [Export and import (git primitives)](docs/en/git.md)
- [Events](docs/en/events.md)
- [Roadmap](docs/en/roadmap.md)

The same documentation in other languages:
[Русский](docs/ru/getting-started.md) ·
[Deutsch](docs/de/getting-started.md) ·
[中文](docs/zh/getting-started.md).

## Requirements

PHP 8.2–8.5, Laravel 11, 12 or 13, `dskripchenko/laravel-admin` ^1.73. No
other runtime dependencies; `symfony/yaml`, when present, is used for full
YAML validation of OpenAPI pages.

## Security

Please report vulnerabilities privately — see [SECURITY.md](SECURITY.md).

## License

MIT — see [LICENSE](LICENSE).
