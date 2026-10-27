# Export und Import (Git-Primitive)

Zwei Services, aus denen eine Git-Synchronisation aufgebaut wird, ohne
Abhängigkeit von einem Versionskontrollsystem: Auschecken, Committen und das
Öffnen von Merge-Requests ist Aufgabe des Aufrufers (Galley erledigt das mit
seinem eigenen VCS-Paket).

## Aufbau

```
getting-started.md          eine Seite ohne Unterseiten
guides/index.md             eine Seite mit Unterseiten…
guides/deploy.md            …und ihre Unterseiten in ihrem Verzeichnis
guides/api.yaml             eine OpenAPI-Seite (ein JSON-Inhalt ist gültiges YAML)
```

Jede Datei beginnt mit YAML-Front-Matter, danach folgt der Seiteninhalt Byte
für Byte:

```markdown
---
title: "Deploy"
slug: "deploy"
labels: ["ops", "runbook"]
position: 0
version: 7
---
# Deploy
…
```

`position` ist die Reihenfolge unter den Geschwistern; `version` ist die
Version, aus der die Datei exportiert wurde. OpenAPI-Dateien tragen denselben
Front-Matter-Block vor der Spezifikation (entfernen Sie ihn, bevor Sie die
Datei an OpenAPI-Werkzeuge übergeben, oder halten Sie diese nur im Wiki).

Das Front Matter ist eine kleine YAML-Teilmenge (`Sync\FrontMatter`):
Skalare in Anführungszeichen und ohne, Flow-Listen (`[a, b]`) und
Block-Listen (`- a`), Kommentare. Eine YAML-Bibliothek wird nicht benötigt.

## Export

```php
use Dskripchenko\LaravelAdminWiki\Sync\SpaceExport;

$export = app(SpaceExport::class);

$files = $export->files($space);                                // ['guides/index.md' => '---…', …]
$paths = $export->export($space, '/tmp/checkout/docs');          // schreibt, liefert die Pfade
$paths = $export->export($space, $dir, root: $guidesPage);       // ein Teilbaum
$paths = $export->export($space, $dir, viewer: $serviceAccount); // ohne Seiten, die dessen Einschränkungen verbergen
```

Seiten im Papierkorb werden nicht exportiert. Dateien von Seiten, die nicht
mehr existieren, werden nicht entfernt: Exportieren Sie in ein sauberes
Verzeichnis oder lassen Sie das VCS die Entfernungen melden.

## Import

```php
use Dskripchenko\LaravelAdminWiki\Sync\GitImport;

$result = app(GitImport::class)->import($space, '/tmp/checkout/docs', reference: $commitSha);

$result->proposed;   // ['guides/deploy.md' => ChangeProposal, …]
$result->unchanged;  // Dateien, die ihrer Seite gleichen (oder der Version, aus der sie exportiert wurden)
$result->unmatched;  // Dateien, deren Slug im Bereich keine Seite hat
$result->failed;     // ['guides/api.yaml' => 'Grund', …]
```

- Eine Datei findet ihre Seite über den `slug` im Front Matter, andernfalls
  über ihren Namen (`deploy.md` → `deploy`, `guides/index.md` → `guides`).
- Eine geänderte Datei wird zu einem [Änderungsvorschlag](proposals.md) mit
  der Quelle `git`, der Referenz `path@commit` und dem `title` aus ihrem
  Front Matter. Ihre Basis ist die exportierte `version`, sodass das
  Annehmen eine Drei-Wege-Zusammenführung mit dem durchführt, was seitdem im
  Panel bearbeitet wurde; ein Konflikt wird beim Annehmen abgelehnt.
- Ein wiederholter Import ersetzt den vorherigen offenen Git-Vorschlag der
  Seite.
- Labels und Positionen in den Dateien werden nicht importiert; neue Dateien
  legen keine Seiten an (sie werden als `unmatched` gemeldet).
- Versteckte Dateien und Verzeichnisse (`.git/…`) sowie symbolische Links
  werden übersprungen; `importFiles($space, [$path => $content])` nimmt die
  Dateien direkt entgegen.
