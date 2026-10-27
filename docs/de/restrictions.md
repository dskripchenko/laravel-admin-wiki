# Seiteneinschränkungen

Wie in Confluence kann eine Seite festlegen, **wer sie ansehen darf** und
**wer sie bearbeiten darf** — zusätzlich zu dem, was Ihre
[`WikiAccess`](access.md) für ihren Bereich erlaubt.

| | Gilt für | Vererbt |
|---|---|---|
| **Ansehen** | die Seite und alle Nachkommen | ja — bei mehreren eingeschränkten Vorfahren muss ein Benutzer jede davon passieren |
| **Bearbeiten** | nur die Seite selbst | nein |

Eine Einschränkung ist eine Liste von **Subjekten**: `user:<id>` und
`group:<name>`. Eine Seite ohne Liste eines Typs ist für diesen Typ nicht
eingeschränkt. Einschränkungen wirken nur **verengend**: Ein in einer Liste
genannter Benutzer braucht trotzdem eine `WikiAccess`, die den Bereich
erlaubt, und niemand — auch keine Bereichsadministratoren — passiert eine
Liste, auf der er nicht steht.

## Gruppen

Das Paket kennt Ihre Gruppen nicht. Binden Sie einen `GroupResolver`, damit
Subjekte der Form `group:<name>` eine Bedeutung bekommen:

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

Der Standard (`NoGroups`) kennt keine: Einschränkungen nennen dann nur
Benutzer.

## Im Code

```php
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;

$restrictions = app(PageRestrictions::class);

$restrictions->set($page, RestrictionType::View, ['group:security', 'user:42'], actor: $user);
$restrictions->set($page, RestrictionType::Edit, ['user:42'], actor: $user);
$restrictions->set($page, RestrictionType::View, []);          // aufheben

$restrictions->subjects($page, RestrictionType::View);          // ['user:7', 'group:security', 'user:42']
$restrictions->canView($user, $page);
$restrictions->canEdit($user, $page);
$restrictions->hiddenPageIds($user);                           // was Page::visibleTo() auslässt
$restrictions->viewRestrictions($page);                        // [['page_id' => …, 'subjects' => […]], …] die nächstgelegene zuerst
$restrictions->restricted($space);                             // die eingeschränkten Seiten eines Bereichs, für seine Administratoren
```

- Eine bloße ID (`42`) bedeutet `user:42`; alles andere als
  `user:`/`group:` wird verworfen.
- **Kein Aussperren:** Ist der handelnde Benutzer von der Liste, die er
  setzt, nicht abgedeckt, wird er hinzugefügt. Bereichsadministratoren
  dürfen die eingeschränkten Seiten eines Bereichs auflisten und
  Einschränkungen aufheben, ohne die Seiten zu sehen.

## Wo es gilt

Über `Access\PageAccess` und `Page::visibleTo()` überall dort, wo das Paket
Seiten liest:

| Ort | |
|---|---|
| `Page::query()->visibleTo($user)` | fügt `id NOT IN (<verborgene Seiten>)` hinzu; Favoriten, zuletzt angesehen, Labels und die Seitenabfragen der Bildschirme laufen darüber |
| Seiten- und Diff-Bildschirme | eine verborgene Seite ist „nicht gefunden“ |
| Baum, Seitenanzahl und Papierkorb des Bereichs, Ziele für Verschieben/Kopieren | `PageTree::visibleTree($space, $user)` lässt verborgene Seiten (und ihre Teilbäume) aus |
| Unterseitenlisten, `{{children}}`, `{{include}}` | verborgene Seiten werden ausgelassen / sind „nicht gefunden“ |
| Bearbeiten, Vorschläge, Kommentare | `canEdit` ergänzt die Bearbeitungseinschränkung; Vorschlagen und Kommentieren erfordern die Leseberechtigung |

Die Menge der verborgenen Seiten wird einmal pro Request und Benutzer
berechnet: Alle Leseeinschränkungen werden gelesen (es sind wenige), und
ihre Teilbäume werden Ebene für Ebene durchlaufen (portables SQL, keine
rekursiven CTEs). Verschieben und Wiederherstellen aktualisieren sie.

## Suchindizes

Einschränkungen ändern, wer eine Seite finden darf. Hören Sie auf
`PageRestrictionsChanged` (`page`, `type`, `subjects`, `pageIds` — die Seite
und bei einer Leseeinschränkung alle ihre Nachkommen —, `userId`; nach dem
Commit) und indizieren Sie diese Seiten neu; speichern Sie
`viewRestrictions($page)` mit dem Dokument und filtern Sie zur Abfragezeit
darauf (ein Benutzer muss zu einem Subjekt jeder Liste passen), oder halten
Sie eingeschränkte Seiten aus dem Index heraus. Auch Verschiebungen ändern
vererbte Einschränkungen: `PageMoved` listet bereits den verschobenen
Teilbaum.

## Panel

- **Mehr → Einschränkungen** auf dem Seitenbildschirm (`setRestrictions`;
  `view_subjects`, `edit_subjects`): für Bearbeiter der Seite.
- Ein Hinweis über der Seite sagt, wer sie ansehen darf (eigene und
  vererbte Einschränkungen) und wer sie bearbeiten darf.
- Reiter **Seiteneinschränkungen** und **Einschränkungen einer Seite
  aufheben** (`liftRestrictions`, `restricted_page`) auf dem
  Bereichsbildschirm: für dessen Administratoren (`admin.wiki.manage` und
  `canAdminister`).
