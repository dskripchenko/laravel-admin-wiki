# Access contract

The panel permissions (`admin.wiki.*`) say what kind of work a role does.
Which spaces a user may read, edit and administer is decided by your
application through `WikiAccess`:

```php
namespace Dskripchenko\LaravelAdminWiki\Contracts;

interface WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool;

    public function canEdit(?Authenticatable $user, Space|Page $target): bool;

    public function canAdminister(?Authenticatable $user, Space $space): bool;

    /**
     * @param  Builder<Space>  $query
     * @return Builder<Space>
     */
    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder;
}
```

- `canEdit` covers creating, editing, publishing, moving, copying, labelling,
  archiving, trashing and restoring pages. A page is passed when the decision
  may depend on the page.
- `canAdminister` covers the space itself: name, description, archive.
- `scopeVisibleSpaces` must filter **in SQL** (where clauses, joins,
  subqueries), never after loading: lists paginate on it, and pages are
  filtered with `whereIn('space_id', <your query>->select('id'))`. Keep it
  consistent with `canView`.
- `$user` is `null` for anonymous callers (a console command, a job).

Where it applies:

| Place | Check |
|---|---|
| `Space::query()->visibleTo($user)`, `Page::query()->visibleTo($user)` | `scopeVisibleSpaces` |
| the space list (resource) | search, read, update, delete only see visible spaces; update needs `canAdminister` |
| space, page and diff screens | the page or space is "not found" unless visible |
| every changing screen method | `admin.wiki.edit` (or `.manage`) **and** `canEdit` / `canAdminister` |
| `{{include}}`, `{{children:…}}` | `canView` of the referenced page's space, for the reader |
| favourites, recently viewed | visible pages only |
| every page lookup, the tree, child lists, macros | the page's [restrictions](restrictions.md) as well |

## Proposals and comments

Suggesting an edit ([change proposals](proposals.md)) and commenting
([inline comments](comments.md)) need a signed-in user who may view the
page. By default that is all. To narrow it, implement the optional
`ContributionAccess` on the same class as your `WikiAccess`:

```php
namespace Dskripchenko\LaravelAdminWiki\Contracts;

interface ContributionAccess
{
    public function canPropose(?Authenticatable $user, Page $page): bool;

    public function canComment(?Authenticatable $user, Page $page): bool;
}
```

The pack still checks viewing first, so these methods can only narrow.
`PermissiveAccess` implements it with "every signed-in user".

## The access path for pages

The pack asks one class, `Access\PageAccess`, about a page: your
`WikiAccess` for the space, then its own narrower rules — the page's
[restrictions](restrictions.md) and `ContributionAccess`. Use it in your
own code when you show wiki pages:

```php
app(PageAccess::class)->canView($user, $page);
app(PageAccess::class)->canEdit($user, $page);
app(PageAccess::class)->canPropose($user, $page);
app(PageAccess::class)->canComment($user, $page);
```

## Binding your implementation

```php
// config/admin-wiki.php
'access' => App\Wiki\ProjectAccess::class,
```

or in a service provider (`scoped` keeps it per request under Octane):

```php
$this->app->scoped(WikiAccess::class, App\Wiki\ProjectAccess::class);
```

Keep the implementation stateless between requests.

## The default

`PermissiveAccess` lets everyone read every space and every signed-in user
edit and administer every space. It suits a single team or a standalone
installation; the panel permissions still apply.

## Example

Personal spaces visible to their owner only, global spaces read-only,
project spaces by membership:

```php
final class ProjectAccess implements WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool
    {
        return $this->scopeVisibleSpaces(Space::query()->whereKey($space->id), $user)->exists();
    }

    public function canEdit(?Authenticatable $user, Space|Page $target): bool
    {
        $space = $target instanceof Page ? $target->space : $target;

        return $user !== null && $space->type !== SpaceType::Global && $this->canView($user, $space);
    }

    public function canAdminister(?Authenticatable $user, Space $space): bool
    {
        return $user !== null && $space->owner_id === (string) $user->getAuthIdentifier();
    }

    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder
    {
        $id = $user === null ? null : (string) $user->getAuthIdentifier();

        return $query->where(fn (Builder $q) => $q
            ->whereIn('type', ['global', 'team'])
            ->orWhere(fn (Builder $q) => $q->where('type', 'personal')->where('owner_id', $id))
            ->orWhere(fn (Builder $q) => $q->where('type', 'project')
                ->whereIn('key', ProjectMember::query()->where('user_id', $id)->select('project_key'))));
    }
}
```
