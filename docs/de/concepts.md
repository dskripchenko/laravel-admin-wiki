# Konzepte

## Bereiche

Ein Bereich (Space) gruppiert Seiten und ist die Einheit der Zugriffskontrolle.

| Feld | |
|---|---|
| `key` | Großbuchstaben, ein lateinischer Buchstabe, dann Buchstaben und Ziffern, bis zu 32 Zeichen; wird in Adressen und Verweisen verwendet (`DOCS/getting-started`) |
| `name`, `description` | die Beschreibung ist Markdown |
| `type` | `project`, `team`, `personal` oder `global` — ein Hinweis für Ihre `WikiAccess` |
| `owner_id` | der Ersteller, als String |
| `home_page_id` | die Seite, mit der sich ein Bereich öffnet; standardmäßig die erste Wurzelseite |
| `archived_at` | ein Kennzeichen; archivierte Bereiche bleiben lesbar |
| `review_required`, `review_rule`, `freshness_days` | [Prüfung und Aktualität](review.md) |

Benutzer-IDs werden als Strings gespeichert, sodass der Host Benutzer über
Ganzzahlen oder UUIDs identifizieren kann; das Paket verknüpft nie mit der
Benutzertabelle.

## Seiten und der Baum

Eine Seite gehört zu einem Bereich und optional zu einer übergeordneten
Seite; Geschwister sind nach `position` geordnet. Der `slug` wird beim
Anlegen aus dem Titel erzeugt (transliteriert, eindeutig im Bereich,
Seiten im Papierkorb eingeschlossen) und ändert sich nicht, wenn sich der
Titel ändert.

Operationen von `PageTree`:

| Methode | |
|---|---|
| `createPage($space, $title, $body, $kind, $parent, $user, $message, $slug)` | mit ihrer ersten Version |
| `move($page, $parent, $space, $position, $user)` | verweigert das Verschieben in den eigenen Teilbaum; beim Verschieben in einen anderen Bereich wird der Teilbaum mitgenommen und kollidierende Slugs werden umbenannt |
| `copy($page, $parent, $space, $withDescendants, $user, $title)` | jede Kopie beginnt bei Version 1 mit dem aktuellen Inhalt und den Labels der Quelle |
| `trash($page, $user)` | löscht die Seite und ihren lebenden Teilbaum weich als einen Stapel |
| `restore($page, $user)` | stellt diesen Stapel wieder her; existiert die übergeordnete Seite nicht mehr, kommt die Wurzel des Stapels an die Wurzel des Bereichs |
| `archive($page)`, `archiveSpace($space)`, `setHomePage($space, $page)` | Kennzeichen |
| `tree($space)`, `ancestors($page)`, `descendantIds($page)` | Lesen |

Teilbäume werden Ebene für Ebene mit `parent_id IN (...)`-Abfragen
durchlaufen — ohne rekursive CTEs, sodass das SQL auf SQLite, MySQL und
PostgreSQL gleichermaßen läuft.

## Seitenarten

- **`markdown`** — Markdown-Text, gerendert vom eingebauten Renderer des
  Panels (Überschriften mit Ankern, Tabellen, Hinweisboxen, ` ```mermaid `-,
  ` ```openapi `- und ` ```flow `-Blöcke), nachdem die [Makros](macros.md)
  expandiert wurden.
- **`openapi`** — ein OpenAPI- oder Swagger-Dokument in YAML oder JSON,
  angezeigt als ein ` ```openapi `-Block, den das Panel als API-Widgets
  darstellt. Beim Speichern muss der Inhalt parsebar sein und auf oberster
  Ebene einen Schlüssel `openapi` oder `swagger` haben. JSON wird vollständig
  geparst; YAML wird mit `symfony/yaml` geparst, wenn die Anwendung es
  installiert hat, andernfalls nur strukturell geprüft (keine Einrückung mit
  Tabulatoren, ein Schlüssel `openapi:`/`swagger:` auf oberster Ebene mit
  einer Version).

## Versionen

Jede Veröffentlichung hängt eine `PageVersion` an: `number` (1, 2, …),
`title`, `body`, `author_id`, `message`, `hash` (SHA-256 des Inhalts),
`created_at`. Versionszeilen werden nie aktualisiert. Die Seite verweist auf
ihre aktuelle Version (`current_version_id`) und spiegelt deren Titel.

```php
$editor = app(PageEditor::class);
$result = $editor->publish($page, $body, $title, $baseVersionId, $user, $message);
$result->version;   // die aktuelle Version nach dem Aufruf
$result->created;   // false, wenn sich nichts geändert hat
$result->merged;    // true, wenn eine veraltete Bearbeitung zusammengeführt wurde

$editor->restoreVersion($page, 3, $user);   // eine neue Version mit dem Inhalt von v3
$editor->diff($editor->version($page, 1), $editor->version($page, 4));
```

## Entwürfe

`saveDraft($page, $user, $body, $title, $baseVersionId)` hält einen Entwurf
pro Benutzer und Seite, zusammen mit der Version, von der er ausging;
`draft()` liest ihn, `discardDraft()` entfernt ihn, und das Veröffentlichen
entfernt den Entwurf des Veröffentlichenden. Der Seitenbildschirm öffnet den
Editor mit dem Entwurf des Benutzers, falls einer existiert.

## Gleichzeitige Bearbeitungen

Eine Bearbeitung trägt die ID der Version, von der sie ausging. Wurde
inzwischen eine andere Version veröffentlicht, führt `publish()` eine
Drei-Wege-Zusammenführung durch: Basis = die Version, von der die
Bearbeitung ausging, „ours“ = der übermittelte Text, „theirs“ = die aktuelle
Version.

- Änderungen an verschiedenen Stellen werden zusammengeführt; das Ergebnis
  wird veröffentlicht und `merged` ist `true`. Ein Titel, den der Bearbeiter
  nicht angefasst hat, behält den Titel der anderen Bearbeitung.
- Überlappende Änderungen werfen `EditConflict` mit der Basis, beiden Seiten
  und dem Zusammenführungsversuch (`toArray()`), einschließlich
  Konfliktmarkierungen im Git-Stil. Das Panel speichert diese markierte
  Zusammenführung als Entwurf des Benutzers, neu aufgesetzt auf der
  aktuellen Version, und antwortet mit `409` und `errorKey: edit_conflict`.

Wird `null` als Basis übergeben, entfällt die Prüfung (ein Import, eine
Wiederherstellung).

## Diff

`Differ` ist eine eigene Myers-Implementierung (keine Drittanbieter-Bibliothek):

```php
$diff = app(Differ::class)->diff($old, $new);
$diff->added; $diff->removed;
$diff->hunks;               // list<Hunk>: alter/neuer Anfang und Anzahl, Zeilen
$diff->toArray();           // dasselbe, für JSON
$diff->unified('v1', 'v2'); // Text wie von `diff -u`
```

Eine Hunk-Zeile hat einen `type` (`context`, `add`, `remove`), ihre
Zeilennummern und ihren Text; eine entfernte Zeile, die einer hinzugefügten
gegenübersteht, trägt außerdem Wort-`segments` (`equal` / `remove` / `add`)
zum Hervorheben innerhalb der Zeile. Ab `content.diff_max_edits` wird ein
geänderter Block als vollständige Ersetzung gemeldet, statt weiter verfeinert
zu werden, was den Speicherverbrauch begrenzt.

`ThreeWayMerge` (diff3) verwendet denselben Diff.

## Labels, Favoriten, Beobachtungen, zuletzt angesehen

`Engagement`:

- `setLabels($page, [...])`, `addLabel`, `removeLabel`, `labels($page)`,
  `labelled($label, $user)` (eine Abfrage sichtbarer Seiten). Labels sind
  kleingeschrieben, Wörter werden mit Bindestrichen verbunden, bis zu 64
  Zeichen.
- `favourite($page, $user, $on)`, `isFavourite`, `favourites($user)`.
- `watch($pageOrSpace, $user, $on)`, `isWatching`, `watcherIds($page)` — die
  Beobachter der Seite und ihres Bereichs, für Ihre Benachrichtigungen.
- `recordView($page, $user)` (der Seitenbildschirm ruft es auf),
  `recentlyViewed($user)`.

Persönliche Listen liefern nur Seiten, die der Benutzer noch sehen darf und
die nicht im Papierkorb liegen.
