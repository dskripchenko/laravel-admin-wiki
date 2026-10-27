# Zugriffsvertrag

Die Panel-Berechtigungen (`admin.wiki.*`) legen fest, welche Art von Arbeit
eine Rolle verrichtet. Welche Bereiche ein Benutzer lesen, bearbeiten und
administrieren darf, entscheidet Ihre Anwendung über `WikiAccess`:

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

- `canEdit` umfasst das Anlegen, Bearbeiten, Veröffentlichen, Verschieben,
  Kopieren, Labeln, Archivieren, Löschen und Wiederherstellen von Seiten.
  Eine Seite wird übergeben, wenn die Entscheidung von der Seite abhängen
  kann.
- `canAdminister` betrifft den Bereich selbst: Name, Beschreibung, Archiv.
- `scopeVisibleSpaces` muss **in SQL** filtern (Where-Klauseln, Joins,
  Unterabfragen), nie nach dem Laden: Listen paginieren darauf, und Seiten
  werden mit `whereIn('space_id', <Ihre Abfrage>->select('id'))` gefiltert.
  Halten Sie es konsistent mit `canView`.
- `$user` ist `null` für anonyme Aufrufer (ein Konsolenbefehl, ein Job).

Wo es gilt:

| Ort | Prüfung |
|---|---|
| `Space::query()->visibleTo($user)`, `Page::query()->visibleTo($user)` | `scopeVisibleSpaces` |
| die Bereichsliste (Ressource) | Suche, Lesen, Aktualisieren, Löschen sehen nur sichtbare Bereiche; Aktualisieren erfordert `canAdminister` |
| Bereichs-, Seiten- und Diff-Bildschirme | die Seite oder der Bereich ist „nicht gefunden“, sofern nicht sichtbar |
| jede ändernde Bildschirmmethode | `admin.wiki.edit` (oder `.manage`) **und** `canEdit` / `canAdminister` |
| `{{include}}`, `{{children:…}}` | `canView` des Bereichs der referenzierten Seite, für den Leser |
| Favoriten, zuletzt angesehen | nur sichtbare Seiten |
| jede Seitenabfrage, der Baum, Unterseitenlisten, Makros | zusätzlich die [Einschränkungen](restrictions.md) der Seite |

## Vorschläge und Kommentare

Das Vorschlagen einer Änderung ([Änderungsvorschläge](proposals.md)) und das
Kommentieren ([Inline-Kommentare](comments.md)) erfordern einen
angemeldeten Benutzer, der die Seite ansehen darf. Standardmäßig genügt das.
Um es einzuschränken, implementieren Sie das optionale `ContributionAccess`
in derselben Klasse wie Ihre `WikiAccess`:

```php
namespace Dskripchenko\LaravelAdminWiki\Contracts;

interface ContributionAccess
{
    public function canPropose(?Authenticatable $user, Page $page): bool;

    public function canComment(?Authenticatable $user, Page $page): bool;
}
```

Das Paket prüft weiterhin zuerst die Leseberechtigung, sodass diese Methoden
nur einschränken können. `PermissiveAccess` implementiert es mit „jeder
angemeldete Benutzer“.

## Der Zugriffspfad für Seiten

Das Paket fragt zu einer Seite eine einzige Klasse, `Access\PageAccess`:
Ihre `WikiAccess` für den Bereich, dann die eigenen engeren Regeln — die
[Einschränkungen](restrictions.md) der Seite und `ContributionAccess`.
Verwenden Sie sie in Ihrem eigenen Code, wenn Sie Wiki-Seiten anzeigen:

```php
app(PageAccess::class)->canView($user, $page);
app(PageAccess::class)->canEdit($user, $page);
app(PageAccess::class)->canPropose($user, $page);
app(PageAccess::class)->canComment($user, $page);
```

## Ihre Implementierung binden

```php
// config/admin-wiki.php
'access' => App\Wiki\ProjectAccess::class,
```

oder in einem Service Provider (`scoped` hält sie unter Octane pro Request):

```php
$this->app->scoped(WikiAccess::class, App\Wiki\ProjectAccess::class);
```

Halten Sie die Implementierung zwischen Requests zustandslos.

## Der Standard

`PermissiveAccess` lässt jeden jeden Bereich lesen und jeden angemeldeten
Benutzer jeden Bereich bearbeiten und administrieren. Das passt für ein
einzelnes Team oder eine eigenständige Installation; die
Panel-Berechtigungen gelten weiterhin.

## Beispiel

Persönliche Bereiche nur für ihren Eigentümer sichtbar, globale Bereiche nur
lesbar, Projektbereiche nach Mitgliedschaft:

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
