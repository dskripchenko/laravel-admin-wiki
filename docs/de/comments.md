# Inline-Kommentare

Kommentare sind Diskussionen, die an einer Passage des Seitentextes
verankert sind, nach dem Vorbild des `TextQuoteSelector` aus der
[W3C Web Annotation](https://www.w3.org/TR/annotation-model/#text-quote-selector):
das **exakte Zitat**, etwas Text **davor** und **danach** (je 32
Codepunkte) und der **Offset**, an dem es begann. Eine Diskussion ohne Zitat
betrifft die Seite als Ganzes.

Zitate werden aus der **Markdown-Quelle** der Seite genommen (dem in der
Version gespeicherten Text), und Offsets zählen Unicode-Codepunkte.

## Diskussionen in neue Versionen übertragen

Immer wenn eine Version aktuell wird (Veröffentlichung, Zusammenführung,
Wiederherstellung, ein angenommener Vorschlag oder eine freigegebene
Prüfung), wird jede offene Diskussion mit Zitat innerhalb derselben
Transaktion erneut gesucht:

1. jedes Vorkommen des exakten Zitats ist ein Kandidat; gibt es keines,
   wird das Zitat mit gelockertem Leerraum versucht (ein neu umbrochener
   Absatz);
2. Kandidaten werden danach bewertet, wie viel des gemerkten Präfixes direkt
   vor ihnen endet und wie viel des gemerkten Suffixes direkt nach ihnen
   beginnt; bei Gleichstand gewinnt der dem gemerkten Offset nächstgelegene;
3. gefunden — die Diskussion wandert dorthin und ihr Kontext wird
   aktualisiert; nicht gefunden — die Diskussion wird **verwaist**. Sie
   behält ihr letztes Zitat und ihren Kontext und wird mit jeder späteren
   Version erneut versucht, sodass sie zurückkehrt, wenn der alte Text
   wiederhergestellt wird.

Erledigte Diskussionen werden nicht übertragen; beim Wiedereröffnen wird
eine Diskussion in der aktuellen Version gesucht. Die Logik steckt in
`Anchoring\QuoteAnchorer`, einer reinen PHP-Klasse ohne Abhängigkeit von
Datenbank oder Framework:

```php
$anchorer = new QuoteAnchorer();
$selector = $anchorer->describe($text, $start, $end);          // ein Bereich → Selektor
$selector = $anchorer->select($text, 'the migrations', near: 120); // ein eingegebenes Zitat → Selektor oder null
$match    = $anchorer->locate($newText, $selector);              // AnchorMatch (start, end, quote, exact, candidates, selector) oder null
```

## Im Code

```php
use Dskripchenko\LaravelAdminWiki\Services\CommentThreads;

$comments = app(CommentThreads::class);

$thread = $comments->start($page, $user, 'Which migrations?', quote: 'the migrations', prefix: 'Run ');
$thread = $comments->startAt($page, $user, 'Why?', start: 120, end: 134);   // ein Bereich des Markdowns
$thread = $comments->start($page, $user, 'Is this page still current?');    // die ganze Seite
$comments->reply($thread, $user, 'All pending ones.');                    // eine Antwort auf eine Antwort reiht sich in die Diskussion ein
$comments->resolve($thread, $user);
$comments->reopen($thread, $user);

$comments->threads($page);   // ['anchored' => [...], 'page' => [...], 'orphaned' => [...], 'resolved' => [...]]
```

- Ein Zitat muss in der aktuellen Version gefunden werden, sonst wird die
  Diskussion abgelehnt; bei mehreren Vorkommen entscheiden das angegebene
  Präfix/Suffix und `near`.
- Eine erledigte Diskussion nimmt keine Antworten an, bis sie wieder
  geöffnet wird.
- `threads()` holt außerdem Diskussionen nach, die noch nicht gegen die
  aktuelle Version geprüft wurden (eine außerhalb von `PageEditor`
  geschriebene Version).

`PageComment` (`wiki_page_comments`): `page_id`, `parent_id` (Antworten),
`version_id` (die Version, gegen die der Anker zuletzt geprüft wurde),
`author_id`, `body`, `quote`, `prefix`, `suffix`, `offset_start`,
`offset_end`, `anchor_status` (`anchored`, `orphaned`, `page`),
`resolved_at`, `resolved_by`.

## Zugriff

Kommentieren erfordert einen angemeldeten Benutzer, der die Seite ansehen
darf; einschränken lässt es sich mit `ContributionAccess::canComment()`
([Zugriff](access.md#vorschläge-und-kommentare)). Erledigen und
Wiedereröffnen: der Autor der Diskussion oder ein Bearbeiter der Seite.

## Panel

- **Kommentieren** (Befehlsleiste, `addComment`): ein Zitatfeld — fügen Sie
  eine Passage der Seite ein; leer für die ganze Seite — und der Kommentar.
- Reiter **Kommentare (N)**: die verankerten Diskussionen in Textreihenfolge
  mit ihrem Zitat, die zur ganzen Seite, die **verwaisten** gesondert und
  die erledigten.
- **Mehr → In einer Diskussion antworten / Erledigen / Wieder öffnen**
  (`replyComment`, `resolveComment`, `reopenComment`; `thread_id`).

Zustand: `comments` mit den Gruppen `anchored`, `page`, `orphaned`,
`resolved`; jede Diskussion hat `id`, `quote`, `start`, `end`, `status`,
`author`, `created_at`, `body`, `resolved_at`, `replies`.

**Noch nicht:** das Markieren eines Bereichs in der gerenderten Seite und
das Hervorheben der verankerten Passagen. Dafür braucht es
Bereichsdekorationen im Markdown-Renderer des Panels und im
WYSIWYG-Editor sowie eine Zuordnung vom gerenderten Text zur
Markdown-Quelle; der Selektor und `startAt()` sind dafür bereit.

## Events

`PageCommentAdded` (`comment`), `CommentThreadResolved` (`thread`,
`resolved`, `userId`), `CommentsReanchored` (`page`, `version`,
`anchoredIds`, `orphanedIds`) — alle nach dem Commit.
