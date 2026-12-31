# Getting started

## Install

```bash
composer require dskripchenko/laravel-admin-wiki
php artisan migrate
```

`AdminWikiServiceProvider` is discovered by Laravel. It merges the config,
loads the migrations and the English translations, binds the services and
registers `AdminWikiPlugin` in `config('admin.plugins')`.

Publish the config to change it:

```bash
php artisan vendor:publish --tag=admin-wiki-config
```

If your application migrates per tenant or keeps its migrations itself,
publish them and turn the automatic loading off:

```bash
php artisan vendor:publish --tag=admin-wiki-migrations
```

```php
// config/admin-wiki.php
'run_migrations' => false,
```

## Configuration

| Key | Default | Meaning |
|---|---|---|
| `run_migrations` | `true` | load the pack's migrations |
| `access` | `PermissiveAccess::class` | the `WikiAccess` implementation (see [Access](access.md)) |
| `users.model` | `null` | the model whose names are shown as authors; `null` — the panel's user model |
| `users.name_attributes` | `['name', 'email']` | attributes tried for a display name |
| `content.max_body` | `1048576` | the largest page body, in bytes |
| `content.include_depth` | `3` | how deep `{{include}}` may nest |
| `content.diff_context` | `3` | unchanged lines around a change in a diff |
| `content.diff_max_edits` | `2000` | past this many edits a changed block is shown as a whole replacement |
| `panel.recent_limit` | `20` | entries in "recently viewed" and favourites |
| `panel.versions_limit` | `50` | versions listed on a page |
| `search` | `true` | the group "Wiki" in the ⌘K palette of the panel, see [search and help](help.md) |
| `mascot_menu` | `true` | add "Wiki" to the menu of [the mascot](https://github.com/dskripchenko/laravel-admin-mascot), when it is installed |

## First steps

1. Give a role `admin.wiki.view`, `admin.wiki.edit` and
   `admin.wiki.spaces.*`.
2. Open **Wiki → Spaces**, create a space with a key such as `DOCS`.
3. Open the space (the key in the list links to it) and create the first
   page — the first root page becomes the space's home page.
4. Edit the page: **Edit** opens the editor, **Save draft** keeps your work,
   **Publish** writes a new version.

## Multi-tenancy and long-running workers

The pack uses the default database connection and plain Eloquent, keeps no
session state and no static caches. Services are bound `scoped`, so Octane
workers and queue jobs get fresh instances per request or job. Only the
macro registry is a singleton — it holds code, not data; register macros at
boot, not per request.

Events implement `ShouldDispatchAfterCommit`: with a request-wide
transaction (as in a tenant-per-schema setup) listeners run only once the
transaction commits.
