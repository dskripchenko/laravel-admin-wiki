# Erste Schritte

## Installation

```bash
composer require dskripchenko/laravel-admin-wiki
php artisan migrate
```

`AdminWikiServiceProvider` wird von Laravel automatisch erkannt. Er führt die
Konfiguration zusammen, lädt die Migrationen und die englischen Übersetzungen,
bindet die Services und registriert `AdminWikiPlugin` in
`config('admin.plugins')`.

Um die Konfiguration anzupassen, veröffentlichen Sie sie:

```bash
php artisan vendor:publish --tag=admin-wiki-config
```

Wenn Ihre Anwendung pro Mandant migriert oder ihre Migrationen selbst
verwaltet, veröffentlichen Sie diese und schalten das automatische Laden ab:

```bash
php artisan vendor:publish --tag=admin-wiki-migrations
```

```php
// config/admin-wiki.php
'run_migrations' => false,
```

## Konfiguration

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `run_migrations` | `true` | die Migrationen des Pakets laden |
| `access` | `PermissiveAccess::class` | die `WikiAccess`-Implementierung (siehe [Zugriff](access.md)) |
| `users.model` | `null` | das Modell, dessen Namen als Autoren angezeigt werden; `null` — das Benutzermodell des Panels |
| `users.name_attributes` | `['name', 'email']` | Attribute, die für einen Anzeigenamen versucht werden |
| `content.max_body` | `1048576` | der größte zulässige Seiteninhalt in Bytes |
| `content.include_depth` | `3` | wie tief `{{include}}` verschachtelt werden darf |
| `content.diff_context` | `3` | unveränderte Zeilen um eine Änderung in einem Diff |
| `content.diff_max_edits` | `2000` | ab dieser Anzahl von Änderungen wird ein geänderter Block als vollständige Ersetzung angezeigt |
| `panel.recent_limit` | `20` | Einträge in „Zuletzt angesehen“ und in den Favoriten |
| `panel.versions_limit` | `50` | auf einer Seite aufgeführte Versionen |
| `search` | `true` | die Gruppe „Wiki“ in der ⌘K-Palette des Panels, siehe [Suche und Hilfe](help.md) |
| `mascot_menu` | `true` | „Wiki“ in das Menü [des Maskottchens](https://github.com/dskripchenko/laravel-admin-mascot) aufnehmen, wenn es installiert ist |

## Erste Schritte im Panel

1. Geben Sie einer Rolle `admin.wiki.view`, `admin.wiki.edit` und
   `admin.wiki.spaces.*`.
2. Öffnen Sie **Wiki → Bereiche** und legen Sie einen Bereich mit einem
   Schlüssel wie `DOCS` an.
3. Öffnen Sie den Bereich (der Schlüssel in der Liste verlinkt darauf) und
   legen Sie die erste Seite an — die erste Wurzelseite wird zur Startseite
   des Bereichs.
4. Bearbeiten Sie die Seite: **Bearbeiten** öffnet den Editor, **Entwurf
   speichern** sichert Ihre Arbeit, **Veröffentlichen** schreibt eine neue
   Version.

## Mandantenfähigkeit und langlebige Worker

Das Paket nutzt die Standard-Datenbankverbindung und reines Eloquent, hält
keinen Sitzungszustand und keine statischen Caches. Die Services sind als
`scoped` gebunden, sodass Octane-Worker und Queue-Jobs pro Request bzw. Job
frische Instanzen erhalten. Nur die Makro-Registry ist ein Singleton — sie
enthält Code, keine Daten; registrieren Sie Makros beim Booten, nicht pro
Request.

Events implementieren `ShouldDispatchAfterCommit`: Bei einer Transaktion, die
den ganzen Request umfasst (wie bei einem Schema-pro-Mandant-Aufbau), laufen
Listener erst, nachdem die Transaktion festgeschrieben wurde.
