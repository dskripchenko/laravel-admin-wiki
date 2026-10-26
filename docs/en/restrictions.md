# Page restrictions

As in Confluence, a page may name **who may view it** and **who may edit
it**, on top of what your [`WikiAccess`](access.md) allows for its space.

| | Applies to | Inherited |
|---|---|---|
| **view** | the page and every descendant | yes — with several restricted ancestors, a user must pass each of them |
| **edit** | the page itself | no |

A restriction is a list of **subjects**: `user:<id>` and `group:<name>`.
A page without a list of a type is not restricted for it. Restrictions only
**narrow**: a user named in a list still needs `WikiAccess` to allow the
space, and nobody — space administrators included — passes a list they are
not on.

## Groups

The pack does not know your groups. Bind a `GroupResolver` to make
`group:<name>` subjects mean something:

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

The default (`NoGroups`) knows none: restrictions then name users only.

## In code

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

- A bare id (`42`) means `user:42`; anything other than `user:`/`group:` is
  dropped.
- **No lock-out:** when the acting user is not covered by the list they
  set, they are added to it. Space administrators may list a space's
  restricted pages and lift restrictions without seeing the pages.

## Where it applies

Through `Access\PageAccess` and `Page::visibleTo()`, everywhere the pack
reads pages:

| Place | |
|---|---|
| `Page::query()->visibleTo($user)` | adds `id NOT IN (<hidden pages>)`; favourites, recently viewed, labels and the screens' page lookups go through it |
| page and diff screens | a hidden page is "not found" |
| the space's tree, page count and trash, move/copy targets | `PageTree::visibleTree($space, $user)` leaves hidden pages (and their subtrees) out |
| child page lists, `{{children}}`, `{{include}}` | hidden pages are left out / "not found" |
| editing, proposals, comments | `canEdit` adds the edit restriction; proposing and commenting need view |

The hidden set is computed once per request and user: all view
restrictions are read (they are few), and their subtrees are walked level
by level (portable SQL, no recursive CTEs). Moves and restores refresh it.

## Search indexes

Restrictions change who may find a page. Listen to
`PageRestrictionsChanged` (`page`, `type`, `subjects`, `pageIds` — the page
and, for a view restriction, all its descendants — `userId`; after commit)
and re-index those pages; store `viewRestrictions($page)` with the document
and filter on it at query time (a user must match one subject of every
list), or keep restricted pages out of the index. Moves change inherited
restrictions too: `PageMoved` already lists the moved subtree.

## Panel

- **More → Restrictions** on the page screen (`setRestrictions`;
  `view_subjects`, `edit_subjects`): for editors of the page.
- A note above the page says who may view it (its own and inherited
  restrictions) and who may edit it.
- **Page restrictions** tab and **Lift a page's restrictions**
  (`liftRestrictions`, `restricted_page`) on the space screen: for its
  administrators (`admin.wiki.manage` and `canAdminister`).
