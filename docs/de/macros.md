# Makros

Bevor eine Markdown-Seite angezeigt wird, werden die darin enthaltenen
Makros zu Markdown expandiert. Die Expansion ist eine reine Funktion des
Textes und eines `RenderContext` (die Seite, der Leser, eine
Seitenabfrage, der URL-Generator und der Zugriffsvertrag), sodass sie leicht
zu testen und außerhalb des Panels auszuführen ist.

## Syntax

- `{{name}}` oder `{{name:argument}}` — ein benanntes Makro. Steht es allein
  in seiner Zeile, ist es ein **Block**-Aufruf, sonst ein **Inline**-Aufruf.
- Muster-Makros erfassen fließenden Text über einen regulären Ausdruck, z. B.
  Issue-Schlüssel wie `GAL-12`.

Makros werden nie innerhalb von umzäunten Codeblöcken, Code-Spans, Links
(Text und Ziel) oder nackten URLs expandiert. Unbekannte `{{names}}` bleiben
unverändert. Ein Makro, das fehlschlägt, zeigt an seiner Stelle eine Warnung,
statt die Seite zu zerstören.

## Eingebaut

| Makro | Ergebnis |
|---|---|
| `{{toc}}`, `{{toc:4}}` | eine Liste der Überschriften der Ebenen 2 bis 3 der Seite (oder bis zur angegebenen Tiefe), verlinkt mit den Ankern, die das Panel rendert |
| `{{children}}`, `{{children:SPACE/slug}}` | Links zu den Unterseiten |
| `{{include:SPACE/slug}}`, `{{include:slug}}` | der aktuelle Inhalt einer anderen Seite, mit deren eigenen expandierten Makros; eine OpenAPI-Seite wird als ` ```openapi `-Block eingebunden |

`{{include}}` verweigert Seiten, die der Leser nicht sehen darf (sie werden
als nicht gefunden gemeldet), Seiten, die sich über einen Zyklus selbst
einbinden, und eine Verschachtelung tiefer als `content.include_depth`.

## Eigene registrieren

Registrieren Sie sie in `boot()` eines Service Providers:

```php
use Dskripchenko\LaravelAdminWiki\Macros\MacroCall;
use Dskripchenko\LaravelAdminWiki\Macros\MacroRegistry;
use Dskripchenko\LaravelAdminWiki\Macros\RenderContext;

public function boot(MacroRegistry $macros): void
{
    // {{issues:project = GAL and status = open}}
    $macros->macro('issues', function (MacroCall $call, RenderContext $context): string {
        $issues = Issue::query()->visibleTo($context->user)->search((string) $call->argument)->limit(20)->get();

        return $issues->map(fn ($i) => '- '.$i->key.' '.$i->title)->implode("\n");
    });

    // GAL-12 → ein Link mit dem aktuellen Status
    $macros->patternUsing('/\b([A-Z][A-Z0-9]+-\d+)\b/', function (array $match, RenderContext $context): string {
        $issue = Issue::findByKey($match[1]);

        return $issue === null ? $match[0] : '['.$issue->key.' · '.$issue->status.'](/admin/r/issues/'.$issue->id.')';
    });
}
```

Oder implementieren Sie `Macro` (`name()`, `expand(MacroCall, RenderContext)`)
bzw. `PatternMacro` (`pattern()`, `replace(array $match, RenderContext)`) und
übergeben Sie es an `register()` / `pattern()`. `forget($name)` entfernt ein
Makro, die eingebauten eingeschlossen.

`MacroCall` trägt `name`, `argument` (oder `null`), `block`, `raw` (der
Aufruf wie geschrieben), `document` (der ganze Text, wie ihn `{{toc}}`
braucht) und `expander` (um verschachteltes Markdown zu expandieren, wie es
`{{include}}` tut). `RenderContext` bietet `page`, `user`, `pages` (ein
`PageLookup`), `urls`, `access`, `resolve('SPACE/slug')`, `canView($page)`,
`urlOf($page)` und `nested($page)`.

Die Registry ist ein Singleton, das sich alle Requests und Mandanten teilen:
Halten Sie Makros zustandslos und lesen Sie requestbezogene Daten aus dem
Kontext. Ein Makro läuft mit dem Vertrauen Ihrer Anwendung — prüfen Sie den
Zugriff, wenn es Daten liest, und halten Sie seine Ausgabe frei von rohem
HTML (das Panel zeigt HTML ohnehin als Text).

## Rendern

```php
$markdown = app(PageRenderer::class)->render($page, $user);            // der aktuelle Inhalt
$markdown = app(PageRenderer::class)->render($page, $user, $draftBody); // ein beliebiger Inhalt
```

Das Ergebnis ist Markdown für den Renderer des Panels (`Layout::markdown()`).
Der Renderer kennt keine Backslash-Escapes, daher werden Daten, die das Paket
in Markdown schreibt (Titel in Links), stattdessen angepasst: Eckige
Klammern im Linktext werden zu ihren vollbreiten Formen.
