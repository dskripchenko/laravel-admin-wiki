# Prüfung und Aktualität

Optional, pro Bereich und unabhängig von einer Prozess-Engine: einfache
Services, Status und Events, die ein Host später aus seiner eigenen
Prozess-Engine heraus steuern kann.

## Seitenstatus

`pages.status` (`PageStatus`) ist die Projektion des Prozesses einer Seite:

| Status | Bedeutung |
|---|---|
| `draft` | eine Version, die noch niemand freigegeben hat: eine neue Seite in einem Bereich mit Prüfung oder eine Bearbeitung einer veröffentlichten Seite, die darauf wartet, zur Prüfung gesendet zu werden (auch nach „Änderungen nötig“ oder einem Zurückziehen) |
| `in_review` | diese Version wartet auf ihre Prüfer |
| `published` | die aktuelle Version ist freigegeben — oder der Bereich braucht keine Prüfung |
| `outdated` | niemand hat die Seite länger als den Aktualitätszeitraum des Bereichs veröffentlicht oder bestätigt |

```
draft ──submit──▶ in_review ──approve (rule met)──▶ published ──freshness──▶ outdated
  ▲                  │ changes needed / withdraw         ▲                     │ confirm / new version
  └──────────────────┘                                    └─────────────────────┘
```

## Bereichseinstellungen

| Spalte | |
|---|---|
| `review_required` | Bearbeitungen veröffentlichter Seiten warten auf Freigabe |
| `review_rule` | `all` (jeder Prüfer gibt frei) oder `any` (einer genügt); der Standard für neue Prüfungen |
| `freshness_days` | nach so vielen Tagen ohne neue Version oder Bestätigung wird eine veröffentlichte Seite `outdated`; null — nie |

## Bearbeiten unter Prüfung

In einem Bereich mit `review_required`:

- eine **neue Seite** erhält ihre erste Version als aktuelle (es gibt
  nichts anderes zu zeigen) und den Status `draft`; ihre Freigabe
  veröffentlicht sie;
- eine **Bearbeitung einer veröffentlichten (oder veralteten) Seite** wird
  als **ausstehende Version** geschrieben (`pages.pending_version_id`); die
  veröffentlichte Version bleibt aktuell und für Leser sichtbar.
  `PageEditor::publish()` liefert `PublishResult::$pending = true` und löst
  `PageVersionDrafted` aus, nicht `PageVersionPublished`;
- weitere Bearbeitungen bauen auf der ausstehenden Version auf
  (gleichzeitige Bearbeitungen werden gegen sie zusammengeführt); eine neue
  Bearbeitung ersetzt eine offene Prüfung der vorherigen;
- angenommene [Änderungsvorschläge](proposals.md) und wiederhergestellte
  Versionen gehen denselben Weg;
- die Freigabe macht die ausstehende Version zur aktuellen:
  `PageVersionPublished`, Kommentare werden übertragen, `verified_at`
  startet den Aktualitätszeitraum.

Versionen, die neuer als die aktuelle sind, wurden nie veröffentlicht: Der
Verlauf und der Diff-Bildschirm zeigen sie nur Bearbeitern der Seite und den
Prüfern der offenen Prüfung.

## Im Code

```php
use Dskripchenko\LaravelAdminWiki\Services\PageReviews;

$reviews = app(PageReviews::class);

$review = $reviews->submit($page, $author, ['17', '23'], ReviewRule::All, 'Updated the SLA table');
$reviews->approve($review, $reviewer, 'Looks right');
$reviews->requestChanges($review, $reviewer, 'Cite the contract clause');
$reviews->withdraw($review, $editor);
$reviews->latest($page);           // die Prüfung der ausstehenden Version, mit Stimmen
$reviews->awaiting($user);         // offene Prüfungen, die auf die Stimme dieses Benutzers warten (eine Abfrage)
$reviews->publishApproved($review);  // eine freigegebene Prüfung veröffentlichen (siehe auto_publish)
$reviews->markOutdated();          // der Aktualitätsdurchlauf; liefert die Seiten-IDs
$reviews->confirmFresh($page, $editor);
```

- Prüfer sind Benutzer-IDs. Der Einreichende ist nie sein eigener Prüfer;
  höchstens 50; jeder stimmt einmal ab.
- `changes_requested` von irgendeinem Prüfer beendet die Prüfung und setzt
  die Seite auf `draft` zurück.
- `PageEditor::setStatus($page, PageStatus::…)` setzt einen Status direkt
  (ein Signal von außen, ein Import).

## Von außen steuern

Jeder Übergang ist ein Event, nach dem Commit:

| Event | |
|---|---|
| `PageStatusChanged` | `page`, `from`, `to`, `userId` — jeder Statuswechsel |
| `PageVersionDrafted` | eine Bearbeitung wurde zur ausstehenden Version |
| `ReviewRequested` | `review` (mit `votes`), `userId` |
| `ReviewVoteCast` | `review`, `vote` |
| `ReviewCompleted` | `review` (`approved` oder `changes_requested`), `published` |

Ist `admin-wiki.review.auto_publish` auf `false` gesetzt, schließt das
Erfüllen der Regel nur die Prüfung ab (`ReviewCompleted` mit
`published = false`); der Host veröffentlicht, wenn sein eigener Prozess es
entscheidet, mit `publishApproved()` (abgelehnt, wenn eine neuere
Bearbeitung die freigegebene Version ersetzt hat). Eine Voreinstellung
„ohne Prüfung“ ist schlicht `review_required = false`.

## Aktualität

```bash
php artisan wiki:mark-outdated
```

Planen Sie den Befehl täglich ein (pro Mandant, wenn die Tabellen in
Mandantenschemata liegen). Er markiert die veröffentlichten, nicht
archivierten Seiten von Bereichen mit `freshness_days` als `outdated`, deren
`verified_at` (oder, falls nie bestätigt, `updated_at`) älter ist. Eine neue
veröffentlichte Version oder **Als aktuell bestätigen** macht die Seite
wieder `published`.

## Panel

- das Abzeichen **Prüfung** (Status) und ein Hinweis, wenn eine Version auf
  Freigabe wartet oder die Seite veraltet ist;
- ein Reiter **Prüfung**: der Diff von der veröffentlichten zur
  ausstehenden Version (für Bearbeiter und Prüfer) und die Stimmen;
- **Zur Prüfung senden** (`submitReview`: `reviewers`, `review_rule`,
  `review_message`) für Bearbeiter einer `draft`-Seite in einem Bereich mit
  Prüfung;
- **Freigeben** / **Änderungen nötig** (`approveReview`, `requestChanges`:
  `review_note`) für die Prüfer der offenen Prüfung;
- **Mehr → Aus der Prüfung zurückziehen** (`withdrawReview`) und **Als
  aktuell bestätigen** (`confirmFresh`) für Bearbeiter;
- der Bearbeitungsdialog öffnet sich für Bearbeiter mit der ausstehenden
  Version;
- Bereichseinstellungen in der Bereichsliste: Prüfung, Regel,
  Aktualitätszeitraum.
