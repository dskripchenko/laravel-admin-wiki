# Panel-Bildschirme

Alle Bildschirme erfordern `admin.wiki.view`. Aktionen, die etwas ändern,
erfordern zusätzlich `admin.wiki.edit` (Bereiche: `admin.wiki.manage`) und
werden außerdem innerhalb der Methode gegen Ihre [`WikiAccess`](access.md)
geprüft, sodass das Ausblenden einer Schaltfläche nie der einzige Schutz ist.

Links zwischen den Bildschirmen erzeugt `PageUrlGenerator` (standardmäßig
`PanelUrls`, unter `config('admin.path')`); binden Sie eine eigene
Implementierung, um sie anderswohin zeigen zu lassen.

## Wiki — `/screens/wiki`

In der Seitenleiste. Reiter: die sichtbaren Bereiche, Ihre Favoriten, zuletzt
angesehene Seiten. Zustand: `spaces`, `favourites`, `recent`.

## Bereiche — Ressource `wiki-spaces`

Die Liste der sichtbaren Bereiche mit Schlüssel, Name, Typ und
Archivierungsdatum; der Schlüssel verlinkt auf den Bereichsbildschirm.
Anlegen (der Schlüssel wird validiert und in Großbuchstaben umgewandelt, der
Ersteller wird Eigentümer), Bearbeiten von Name, Typ, Beschreibung und den
Einstellungen für die [Prüfung](review.md): Prüfung erforderlich, Regel,
Aktualitätszeitraum.

## Seitenvorlagen — Ressource `wiki-templates`

Globale Vorlagen und die der sichtbaren Bereiche; siehe
[Vorlagen](templates.md).

## Bereich — `/screens/wiki-space?space=KEY`

Schlüssel, Typ, Eigentümer, Seitenanzahl, Status, die Beschreibung, dann
Reiter:

- **Seiten** — der Baum als verschachtelte Liste von Links (Start- und
  archivierte Seiten markiert);
- **Papierkorb** — was gelöscht wurde, eine Zeile pro Stapel.

Aktionen: **Neue Seite** (Titel, Art, übergeordnete Seite), **Aus einer
Vorlage** ([Vorlagen](templates.md), `createFromTemplate`), **Aus dem
Papierkorb wiederherstellen**, **Beobachten**, **Archivieren** und
**Einschränkungen einer Seite aufheben** (`liftRestrictions`; beide
`manage` + `canAdminister`). Administratoren erhalten zusätzlich einen
Reiter **Seiteneinschränkungen** mit den eingeschränkten Seiten.

Seiten, die dem Benutzer durch [Einschränkungen](restrictions.md) verborgen
sind, fehlen im Baum, in der Seitenanzahl und im Papierkorb.

Zustand: `space_id`, `key`, `name`, `type`, `owner`, `status`, `pages`,
`watching`, `trash`.

## Seite — `/screens/wiki-page?space=KEY&slug=…`

Ohne `slug` öffnet sich die Startseite des Bereichs. Das Öffnen der Seite
vermerkt sie unter „Zuletzt angesehen“.

- Brotkrumennavigation (Bereich / Vorfahren / Seite);
- Version, Datum, Autor, Labels, Status, Ihr Entwurf, der Hilfeschlüssel (nur für Bearbeitende);
- Reiter: **Seite** (gerendert, mit Inhaltsverzeichnis), **Unterseiten**,
  **Verlauf** (jede Version verlinkt auf ihre Änderungen), **Kommentare**
  (Inline-Diskussionen, verwaiste gesondert), **Vorschläge** (offene
  Änderungsvorschläge mit ihren Diffs).

Aktionen:

| Aktion | Methode | |
|---|---|---|
| Bearbeiten | öffnet das Modal `wiki-edit` | Titel, Inhalt (das `Markdown`-Feld des Kerns; `Code` mit YAML für OpenAPI-Seiten), Nachricht; Fußzeile: **Entwurf speichern** (`saveDraft`), **Veröffentlichen** (`publish`) |
| Neue Unterseite | `createChild` | |
| Aus einer Vorlage | `createFromTemplate` | eine Unterseite aus einer [Vorlage](templates.md) |
| Zu Favoriten hinzufügen / Beobachten | `toggleFavourite`, `toggleWatch` | |
| Änderung vorschlagen | `proposeChange` | für Leser, die nicht bearbeiten dürfen; siehe [Vorschläge](proposals.md) |
| Kommentieren | `addComment` | `comment_quote` (leer: die ganze Seite), `comment_body`; siehe [Kommentare](comments.md) |
| Zur Prüfung senden | `submitReview` | `reviewers`, `review_rule`, `review_message`; siehe [Prüfung](review.md) |
| Freigeben / Änderungen nötig | `approveReview`, `requestChanges` | Prüfer; `review_note` |
| Mehr → Aus der Prüfung zurückziehen / Als aktuell bestätigen | `withdrawReview`, `confirmFresh` | Bearbeiter |
| Mehr → Einschränkungen | `setRestrictions` | `view_subjects`, `edit_subjects`; siehe [Einschränkungen](restrictions.md) |
| Mehr → Antworten / Erledigen / Diskussion wieder öffnen | `replyComment`, `resolveComment`, `reopenComment` | `thread_id`, `reply_body` |
| Mehr → Vorschlag annehmen / ablehnen | `acceptProposal`, `rejectProposal` | Bearbeiter; `proposal_id`, `decision_note` |
| Mehr → Versionen vergleichen | `compare` | leitet zum Diff-Bildschirm weiter |
| Mehr → Version wiederherstellen | `restoreVersion` | |
| Mehr → Verschieben / Kopieren | `move`, `copy` | Ziel: die Wurzel eines Bereichs (`space:KEY`) oder eine Seite (`page:ID`); Verschieben nimmt eine Position unter den Geschwistern, Kopieren einen Titel und „mit Unterseiten“ |
| Mehr → Labels | `setLabels` | |
| Mehr → Hilfe für einen Bildschirm | `setHelpKey` | Bearbeitende; `help_key`; siehe [Suche und Hilfe](help.md) |
| Mehr → Archivieren | `toggleArchive` | |
| Mehr → Entwurf verwerfen | `discardDraft` | |
| Mehr → In den Papierkorb | `trash` | die Seite mit ihrem Teilbaum; leitet zum Bereich weiter |

`publish` nimmt `page_id`, `body`, `edit_title`, `message` und
`base_version_id` entgegen (der Bildschirmzustand trägt sie). Eine veraltete,
aber zusammenführbare Bearbeitung wird mit `extra.merged = true`
veröffentlicht; eine konfliktbehaftete antwortet mit `409`:

```json
{
  "success": false,
  "payload": {
    "errorKey": "edit_conflict",
    "message": "The page changed while you were editing it. …",
    "conflict": {
      "page_id": 5, "base_version": 3, "current_version": 4, "current_version_id": 17,
      "base": "…", "theirs": "…", "ours": "…",
      "merge": {"clean": false, "text": "… <<<<<<< your edit …", "conflicts": [{"base": "…", "ours": "…", "theirs": "…"}]}
    }
  }
}
```

und der Entwurf des Benutzers enthält nun die markierte Zusammenführung auf
Basis der aktuellen Version: Ein erneutes Öffnen des Editors zeigt sie.

Zustand: `page_id`, `space`, `slug`, `title`, `kind`, `version`, `updated_at`,
`author`, `status`, `labels`, `help_key`, `favourite`, `watching`, `has_draft`,
`draft_saved_at`, `edit_title`, `body`, `base_version_id`, `message`,
`children`, `versions`, `current_version_id`, `proposals`, `comments`,
`restrictions` (`view`, `edit`, `inherited`), `page_status`, `review_required`,
`pending_version`, `review` (`id`, `status`, `rule`, `votes`). Während einer
Prüfung beginnt der Bearbeitungsdialog (`body`, `edit_title`,
`base_version_id`) für Bearbeiter bei der ausstehenden Version.

## Diff — `/screens/wiki-diff?space=KEY&slug=…&from=N&to=M`

Eine Zusammenfassung, die Titel beider Versionen und der Unified-Diff in
einem Codeblock. Der Zustand trägt das strukturierte Ergebnis für eine
reichhaltigere Ansicht: `added`, `removed`, `hunks` (Zeilen mit
Wort-`segments`), `unified`.

## Ein Eintrag im Menü des Maskottchens

Ist `dskripchenko/laravel-admin-mascot` installiert, nimmt das Paket „Wiki“ in
das Menü auf, das sich per Klick auf das Maskottchen öffnet. Den Eintrag sehen
nur Personen mit `admin.wiki.view`; er führt zu `/{admin.path}/screens/wiki` und
folgt damit dem Pfad, den Sie dem Panel gegeben haben (auch einem Panel im
Wurzelverzeichnis). Das Maskottchen ist in `composer.json` ein Vorschlag
(`suggest`), keine Anforderung: ohne es ändert sich nichts. Mit
`'mascot_menu' => false` in `config/admin-wiki.php` bleibt der Eintrag draußen.

## Bekannte Grenzen der Panel-Integration

- **Noch keine Diff-Komponente im Panel** — der Diff wird als
  Unified-Text angezeigt; die strukturierten Hunks liegen im Zustand für eine
  solche bereit.
- **Der Baum ist eine Liste von Links.** Die Baumansicht des Kerns bedient
  eine ganze hierarchische Ressource, nach Beschriftung geordnet; sie lässt
  sich weder über die Seitenadresse auf einen Bereich eingrenzen noch nach
  Position ordnen und kennt kein Drag-and-drop. Umsortiert wird mit
  **Verschieben** und einer Position.
- **Kein zeitgesteuertes automatisches Speichern.** Bildschirme haben keinen
  clientseitigen Timer; Entwürfe werden mit **Entwurf speichern** gesichert
  (oder durch einen eigenen Client, der `saveDraft` aufruft).
- **Kommentare nehmen das Zitat als Text entgegen.** Das Markieren einer
  Passage in der gerenderten Seite und das Hervorheben verankerter Passagen
  erfordern Bereichsdekorationen im Renderer und im WYSIWYG-Editor.
- **Keine Anwesenheitsanzeige / weichen Sperren.** Gleichzeitige
  Bearbeitungen werden beim Veröffentlichen durch die Zusammenführung
  behandelt.
