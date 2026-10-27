# Änderungsvorschläge

Ein einziger Mechanismus für Bearbeitungen, die nicht direkt veröffentlicht
werden:

- ein Leser ohne Bearbeitungsrecht schlägt im Panel eine Änderung vor;
- ein Sprachmodell schlägt vor, eine Seite auf den neuesten Stand zu
  bringen;
- ein Git-Import bringt eine geänderte Datei herein (siehe
  [Export und Import](git.md)).

Ein Vorschlag enthält einen **vollständigen neuen Inhalt** (und Titel) einer
Seite, die Version, gegen die er geschrieben wurde, seine Quelle, eine
Begründung und belegende Links. Ein Bearbeiter sieht ihn als Diff und nimmt
ihn an oder lehnt ihn ab. Das Annehmen veröffentlicht eine neue Version
**im Namen des annehmenden Benutzers**, mit dem Vorschlag und seiner Quelle
in der Versionsnachricht.

## Modell

`ChangeProposal` (`wiki_change_proposals`):

| Feld | |
|---|---|
| `page_id`, `base_version_id` | die Seite und die Version, gegen die der Inhalt geschrieben wurde |
| `title`, `body` | der vorgeschlagene Zustand |
| `source` | `user`, `llm` oder `git` (`ProposalSource`) |
| `rationale`, `links` | warum, und woher (eine Liste von URLs oder Verweisen, bis zu 20) |
| `reference` | bei automatisierten Vorschlägen: ein Dateipfad und Commit, eine Lauf-ID |
| `author_id` | der Vorschlagende; `null` bei einem automatisierten |
| `status` | `open`, `accepted`, `rejected`, `superseded` (`ProposalStatus`) |
| `decided_by`, `decided_at`, `decision_note` | wer entschieden hat, wann und warum |
| `version_id` | die beim Annehmen geschriebene Version |
| `superseded_by` | der Vorschlag, der diesen ersetzt hat |

## Im Code

```php
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;

$proposals = app(ChangeProposals::class);

$proposal = $proposals->propose(
    $page,
    $newBody,
    ProposalSource::Llm,
    author: null,
    rationale: 'The endpoint was renamed in v2.3',
    links: ['https://git.example.com/api/-/merge_requests/42'],
    baseVersionId: $versionTheModelRead,   // null: die aktuelle Version
    reference: 'run:7f3a',
);

$proposals->diff($proposal);      // DiffResult: Basisversion → Vorschlag
$proposals->preview($proposal);   // MergeResult mit der aktuellen Version, oder null, wenn für sie geschrieben
$proposals->accept($proposal, $editor, note: 'Thanks');   // PublishResult
$proposals->reject($proposal, $editor, note: 'Not accurate');
$proposals->open($page);          // offene Vorschläge, die ältesten zuerst
```

- Ein Vorschlag, der weder Inhalt noch Titel ändert, wird abgelehnt; der
  Inhalt wird wie ein veröffentlichter validiert (Größe, UTF-8, OpenAPI).
- **Ersetzen.** Ein neuer Vorschlag ersetzt die offenen Vorschläge
  derselben Seite, Quelle und desselben Autors: Ein korrigierter Vorschlag
  oder ein wiederholter Import häuft sich nicht an. Die ersetzten erhalten
  `superseded` und `superseded_by`.
- **Annehmen** veröffentlicht über `PageEditor::publish()` mit der
  Basisversion des Vorschlags. Hat sich die Seite inzwischen
  weiterentwickelt, wird die Änderung per Drei-Wege-Zusammenführung mit der
  aktuellen Version kombiniert; eine saubere Zusammenführung wird
  veröffentlicht, ein Konflikt wirft `ProposalConflict` (eine
  `WikiException`, die den `EditConflict` trägt), und der Vorschlag
  **bleibt offen**. Der eigene Entwurf des annehmenden Benutzers bleibt
  unberührt. Die Versionsnachricht lautet
  `Accepted proposal #12 (source: llm): <erste Zeile der Begründung>`.
  Auf einer Seite unter [Prüfung](review.md) wartet die Version wie jede
  andere Bearbeitung auf Freigabe.
- Annehmen und Ablehnen sperren die Zeile des Vorschlags: Zwei Bearbeiter,
  die gleichzeitig entscheiden, veröffentlichen ihn nicht beide; der zweite
  erhält „bereits entschieden“.

Der Service prüft keinen Zugriff; das entscheidet der Aufrufer (das Panel
tut es, siehe unten).

## Wer vorschlagen darf

Erforderlich sind die Leseberechtigung für die Seite (Bereich und
[Einschränkungen](restrictions.md)) und eine Anmeldung. Standardmäßig genügt
das. Um selbst zu entscheiden, implementieren Sie das optionale
`ContributionAccess` in Ihrer `WikiAccess`-Klasse — siehe
[Zugriff](access.md#vorschläge-und-kommentare).

Das Entscheiden erfordert die Berechtigung `admin.wiki.edit` und `canEdit`
für die Seite.

## Panel

- **Änderung vorschlagen** (Befehlsleiste, Methode `proposeChange`) —
  angezeigt für diejenigen, die ansehen und vorschlagen, aber nicht
  bearbeiten dürfen. Titel, Inhalt (derselbe Editor wie beim Bearbeiten),
  „warum sich das ändern sollte“, Links. Die Basisversion ist die, die der
  Leser gesehen hat (`current_version_id` im Zustand).
- Reiter **Vorschläge (N)** — ein Abschnitt pro offenem Vorschlag: Quelle,
  Autor, Datum, Begründung, Links, ob er auf die aktuelle Version passt,
  sich sauber zusammenführen lässt oder kollidiert, und der Unified-Diff.
- **Mehr → Vorschlag annehmen / Vorschlag ablehnen** (`acceptProposal`,
  `rejectProposal`; `proposal_id`, `decision_note`) — für Bearbeiter. Ein
  kollidierender Vorschlag antwortet mit 422 und dem Grund.

Zustand: `proposals` — `id`, `source`, `title`, `author`, `created_at`,
`rationale`, `links`, `reference`, `base_version`, `applies`
(`current|merges|conflicts`), `added`, `removed`, `unified`.

## Events

`ChangeProposalSubmitted` (`proposal`, `supersededIds`),
`ChangeProposalAccepted` (`proposal`, `version`, `userId`),
`ChangeProposalRejected` (`proposal`, `userId`) — alle nach dem Commit.
