# Search and help for screens

Two ways the rest of the panel reaches the wiki: its pages are found in the
⌘K palette, and a page can be the help text of a screen.

## Search in the palette

The pack adds the group **Wiki** to the ⌘K palette of the panel. It needs
`dskripchenko/laravel-admin` ^1.73, the first release with search providers.

- The group is asked only for people who hold `admin.wiki.view`.
- A query of two characters or more finds pages by title. From three
  characters the text is searched too, after the titles. At most five pages
  are listed; the subtitle is the name of the space.
- A person finds what the screens of the wiki would show them: spaces
  through your [`WikiAccess`](access.md), minus the pages their
  [restrictions](restrictions.md) hide. Archived pages and the trash are
  left out.
- Only approved text is searched. A new page whose first version still waits
  for [review](review.md) is not found, and an edit that waits for review is
  not searched: the current version is.
- The match is `LIKE` (`ILIKE` on PostgreSQL), so letter case follows the
  collation of your database. `%` and `_` in a query are taken literally.
- A result opens the page screen.

`'search' => false` in `config/admin-wiki.php` keeps the group out, for a
host that searches its pages another way.

## Help for a screen

A page can say which screen of the panel it explains. The key of that screen
is the **help key** of the page:

| Key | The screen |
|---|---|
| `dashboard` | the home page of the panel |
| `r/{slug}` | the resource with that slug, for example `r/users` |
| `screens/{key}` | a screen, for example `screens/wiki` |
| `settings/{slug}` | a group of settings |

A key is unique: one page explains a screen, and a key held by a trashed page
stays taken until the page is deleted for good. Letters, digits, `_`, `.` and
`-` are allowed after the prefix, up to 63 characters. Keys are not checked
against the panel, so a page may be written before its screen exists. The
key is stored in `wiki_pages.help_key`; run `php artisan migrate` after an
upgrade.

### In the panel

On the page screen an editor (`admin.wiki.edit`, and the access of the space)
chooses **More → Help for a screen**, types the key and saves (`setHelpKey`).
An empty key clears it. The key is listed with the details of the page,
for editors only. A malformed key, or one that another page holds, is refused
with a message.

### In code

```php
use Dskripchenko\LaravelAdminWiki\Services\PageHelp;

$help = app(PageHelp::class);

$help->assign($page, 'r/users');   // set; null or '' clears; WikiException when malformed or taken
$help->keys($user);                // ['dashboard', 'r/users', …]: keys that have a card for this user, in order, at most 200
$help->hint('r/users', $user);     // ['title' => …, 'text' => …, 'url' => …] or null
```

`hint()` returns the card of a key:

- `title`: the title of the page;
- `text`: the first paragraph of the page as plain text, at most 280
  characters, cut at a word and ended with `…`. Headings, code, tables,
  macros, images and markup are skipped. An OpenAPI page has an empty `text`;
- `url`: the address of the page, with the path of the panel.

It returns `null` when no page holds the key, and also when the person must
not read it: they lack `admin.wiki.view`, `WikiAccess` or a restriction hides
the page, the page is archived or trashed, or its first version waits for
review. The two cases are not told apart, so a card cannot be used to learn
that a hidden page exists. Nothing is cached: the card follows the current
version, and access is checked on every call.

The service has no HTTP address of its own. The host, or a pack such as a
mascot, calls it from its own endpoint and decides how the card looks.
