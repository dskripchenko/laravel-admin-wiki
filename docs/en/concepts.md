# Concepts

## Spaces

A space groups pages and is the unit of access control.

| Field | |
|---|---|
| `key` | upper case, a Latin letter then letters and digits, up to 32; used in addresses and references (`DOCS/getting-started`) |
| `name`, `description` | the description is Markdown |
| `type` | `project`, `team`, `personal` or `global` — a hint for your `WikiAccess` |
| `owner_id` | the creator, as a string |
| `home_page_id` | the page a space opens on; the first root page by default |
| `archived_at` | a flag; archived spaces are still readable |
| `review_required`, `review_rule`, `freshness_days` | [review and freshness](review.md) |

User ids are stored as strings, so the host may key users by integers or
UUIDs; the pack never joins to the user table.

## Pages and the tree

A page belongs to a space and optionally to a parent page; siblings are
ordered by `position`. The `slug` is generated from the title on creation
(transliterated, unique in the space, trashed pages included) and does not
change when the title does.

`PageTree` operations:

| Method | |
|---|---|
| `createPage($space, $title, $body, $kind, $parent, $user, $message, $slug)` | with its first version |
| `move($page, $parent, $space, $position, $user)` | refuses moving into its own subtree; into another space carries the subtree and renames colliding slugs |
| `copy($page, $parent, $space, $withDescendants, $user, $title)` | each copy starts at version 1 with the source's current body and labels |
| `trash($page, $user)` | soft-deletes the page and its live subtree as one batch |
| `restore($page, $user)` | restores that batch; when the parent is gone the root of the batch goes to the space root |
| `archive($page)`, `archiveSpace($space)`, `setHomePage($space, $page)` | flags |
| `tree($space)`, `ancestors($page)`, `descendantIds($page)` | reading |

Subtrees are walked level by level with `parent_id IN (...)` queries — no
recursive CTEs, so the SQL runs on SQLite, MySQL and PostgreSQL alike.

## Page kinds

- **`markdown`** — Markdown text, rendered by the panel's built-in renderer
  (headings with anchors, tables, callouts, ` ```mermaid `, ` ```openapi `,
  ` ```flow ` blocks) after [macros](macros.md) are expanded.
- **`openapi`** — an OpenAPI or Swagger document in YAML or JSON, shown as
  one ` ```openapi ` block, which the panel draws as API widgets. On save the
  body must parse and have an `openapi` or `swagger` key at the top. JSON is
  parsed fully; YAML is parsed with `symfony/yaml` when the application has
  it, otherwise only checked structurally (no tab indentation, a top-level
  `openapi:`/`swagger:` key with a version).

## Versions

Every publish appends a `PageVersion`: `number` (1, 2, …), `title`, `body`,
`author_id`, `message`, `hash` (SHA-256 of the body), `created_at`. Version
rows are never updated. The page points at its current version
(`current_version_id`) and mirrors its title.

```php
$editor = app(PageEditor::class);
$result = $editor->publish($page, $body, $title, $baseVersionId, $user, $message);
$result->version;   // the current version after the call
$result->created;   // false when nothing changed
$result->merged;    // true when a stale edit was merged

$editor->restoreVersion($page, 3, $user);   // a new version with the body of v3
$editor->diff($editor->version($page, 1), $editor->version($page, 4));
```

## Drafts

`saveDraft($page, $user, $body, $title, $baseVersionId)` keeps one draft per
user and page, together with the version it started from; `draft()` reads
it, `discardDraft()` removes it, and publishing removes the publisher's
draft. The page screen opens the editor on the user's draft when there is
one.

## Concurrent edits

An edit carries the id of the version it started from. If another version
was published meanwhile, `publish()` merges three-way: base = the version
the edit started from, ours = the submitted text, theirs = the current
version.

- Changes in different places merge; the result is published and
  `merged` is `true`. A title the editor did not touch keeps the other
  edit's title.
- Overlapping changes throw `EditConflict` with the base, both sides and the
  merge attempt (`toArray()`), including git-style conflict markers. The
  panel saves that marked-up merge as the user's draft, rebased on the
  current version, and answers `409` with `errorKey: edit_conflict`.

Passing `null` as the base skips the check (an import, a restore).

## Diff

`Differ` is an own Myers implementation (no third-party library):

```php
$diff = app(Differ::class)->diff($old, $new);
$diff->added; $diff->removed;
$diff->hunks;               // list<Hunk>: old/new start and count, lines
$diff->toArray();           // the same, for JSON
$diff->unified('v1', 'v2'); // `diff -u` text
```

A hunk line has a `type` (`context`, `add`, `remove`), its line numbers and
text; a removed line paired with an added one also carries word `segments`
(`equal` / `remove` / `add`) for highlighting inside the line. Past
`content.diff_max_edits` a changed block is reported as a whole
replacement rather than refined further, which bounds memory.

`ThreeWayMerge` (diff3) uses the same diff.

## Labels, favourites, watches, recently viewed

`Engagement`:

- `setLabels($page, [...])`, `addLabel`, `removeLabel`, `labels($page)`,
  `labelled($label, $user)` (a query of visible pages). Labels are lower
  case, words joined with dashes, up to 64 characters.
- `favourite($page, $user, $on)`, `isFavourite`, `favourites($user)`.
- `watch($pageOrSpace, $user, $on)`, `isWatching`, `watcherIds($page)` — the
  page's and its space's watchers, for your notifications.
- `recordView($page, $user)` (the page screen calls it),
  `recentlyViewed($user)`.

Personal lists only return pages the user may still see and that are not
in the trash.
