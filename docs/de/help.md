# Suche und Hilfe für Bildschirme

Zwei Stellen, an denen das übrige Panel auf das Wiki zugreift: Seiten werden
in der ⌘K-Palette gefunden, und eine Seite kann der Hilfetext eines
Bildschirms sein.

## Suche in der Palette

Das Paket fügt der ⌘K-Palette des Panels die Gruppe **Wiki** hinzu. Es
erfordert `dskripchenko/laravel-admin` ^1.73, die erste Version mit
Suchanbietern.

- Die Gruppe wird nur für Personen abgefragt, die `admin.wiki.view` besitzen.
- Eine Anfrage ab zwei Zeichen findet Seiten nach dem Titel. Ab drei Zeichen
  wird auch der Text durchsucht, nach den Titeln. Es werden höchstens fünf
  Seiten aufgelistet; die Unterzeile ist der Name des Bereichs.
- Eine Person findet, was ihr die Bildschirme des Wikis zeigen würden:
  Bereiche über Ihre [`WikiAccess`](access.md), abzüglich der Seiten, die
  ihre [Einschränkungen](restrictions.md) ausblenden. Archivierte Seiten
  und der Papierkorb bleiben außen vor.
- Durchsucht wird nur freigegebener Text. Eine neue Seite, deren erste
  Version noch auf die [Prüfung](review.md) wartet, wird nicht gefunden,
  und eine Bearbeitung, die auf Prüfung wartet, wird nicht durchsucht: Es
  zählt die aktuelle Version.
- Der Treffer beruht auf `LIKE` (`ILIKE` bei PostgreSQL), daher folgt die
  Groß-/Kleinschreibung der Kollation Ihrer Datenbank. `%` und `_` in einer
  Anfrage werden wörtlich genommen.
- Ein Ergebnis öffnet den Seitenbildschirm.

`'search' => false` in `config/admin-wiki.php` lässt die Gruppe weg, falls
der Host seine Seiten anders durchsucht.

## Hilfe für einen Bildschirm

Eine Seite kann angeben, welchen Bildschirm des Panels sie erklärt. Der
Schlüssel dieses Bildschirms ist der **Hilfeschlüssel** der Seite:

| Schlüssel | Der Bildschirm |
|---|---|
| `dashboard` | die Startseite des Panels |
| `r/{slug}` | die Ressource mit diesem Slug, zum Beispiel `r/users` |
| `screens/{key}` | ein Bildschirm, zum Beispiel `screens/wiki` |
| `settings/{slug}` | eine Gruppe von Einstellungen |

Ein Schlüssel ist eindeutig: Einen Bildschirm erklärt eine Seite, und ein
Schlüssel einer Seite im Papierkorb bleibt belegt, bis die Seite endgültig
gelöscht wird. Nach dem Präfix sind Buchstaben, Ziffern, `_`, `.` und `-`
erlaubt, bis zu 63 Zeichen. Die Schlüssel werden nicht gegen das Panel
geprüft, sodass eine Seite geschrieben werden kann, bevor es ihren
Bildschirm gibt. Der Schlüssel liegt in `wiki_pages.help_key`; führen Sie
nach einem Upgrade `php artisan migrate` aus.

### Im Panel

Auf dem Seitenbildschirm wählt eine Bearbeiterin oder ein Bearbeiter
(`admin.wiki.edit` und Zugriff auf den Bereich) **Mehr → Hilfe für einen
Bildschirm**, gibt den Schlüssel ein und speichert (`setHelpKey`). Ein
leerer Schlüssel entfernt die Hilfe. Der Schlüssel steht bei den Angaben zur
Seite, nur für Bearbeitende sichtbar. Ein fehlerhafter Schlüssel oder einer,
den eine andere Seite belegt, wird mit einer Meldung abgelehnt.

### Im Code

```php
use Dskripchenko\LaravelAdminWiki\Services\PageHelp;

$help = app(PageHelp::class);

$help->assign($page, 'r/users');   // setzen; null oder '' entfernt; WikiException bei fehlerhaftem oder belegtem Schlüssel
$help->keys($user);                // ['dashboard', 'r/users', …]: Schlüssel mit Karte für diese Person, in Reihenfolge, höchstens 200
$help->hint('r/users', $user);     // ['title' => …, 'text' => …, 'url' => …] oder null
```

`hint()` liefert die Karte eines Schlüssels:

- `title`: der Titel der Seite;
- `text`: der erste Absatz der Seite als einfacher Text, höchstens 280
  Zeichen, an einer Wortgrenze gekürzt und mit `…` beendet. Überschriften,
  Code, Tabellen, Makros, Bilder und Auszeichnung werden übersprungen. Eine
  OpenAPI-Seite hat einen leeren `text`;
- `url`: die Adresse der Seite, mit dem Pfad des Panels.

Es gibt `null` zurück, wenn keine Seite den Schlüssel trägt, und auch dann,
wenn die Person sie nicht lesen darf: Ihr fehlt `admin.wiki.view`,
`WikiAccess` oder eine Einschränkung blendet die Seite aus, die Seite ist
archiviert oder im Papierkorb, oder ihre erste Version wartet auf Prüfung.
Beide Fälle werden nicht unterschieden, sodass sich über eine Karte nicht
erfahren lässt, dass eine verborgene Seite existiert. Es wird nichts
zwischengespeichert: Die Karte folgt der aktuellen Version, und der Zugriff
wird bei jedem Aufruf geprüft.

Der Dienst hat keine eigene HTTP-Adresse. Der Host oder ein Paket, etwa ein
Maskottchen, ruft ihn aus seinem eigenen Endpunkt auf und entscheidet, wie
die Karte aussieht.
