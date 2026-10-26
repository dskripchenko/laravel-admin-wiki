# Macros

Before a Markdown page is shown, macros in it are expanded into Markdown.
Expansion is a pure function of the text and a `RenderContext` (the page,
the reader, a page lookup, the URL generator and the access contract), so
it is easy to test and to run outside the panel.

## Syntax

- `{{name}}` or `{{name:argument}}` — a named macro. Alone on its line it is
  a **block** call, otherwise **inline**.
- Pattern macros match running text by a regular expression, e.g. issue keys
  like `GAL-12`.

Macros are never expanded inside fenced code blocks, code spans, links
(text and target) or bare URLs. Unknown `{{names}}` are left as they are. A
macro that fails shows a warning in its place instead of breaking the page.

## Built in

| Macro | Result |
|---|---|
| `{{toc}}`, `{{toc:4}}` | a list of the page's headings of levels 2 to 3 (or the given depth), linked to the anchors the panel renders |
| `{{children}}`, `{{children:SPACE/slug}}` | links to the child pages |
| `{{include:SPACE/slug}}`, `{{include:slug}}` | the current body of another page, with its own macros expanded; an OpenAPI page is included as an ` ```openapi ` block |

`{{include}}` refuses pages the reader may not see (reporting them as not
found), pages that include themselves through a cycle, and nesting deeper
than `content.include_depth`.

## Registering your own

Register in a service provider's `boot()`:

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

    // GAL-12 → a link with the live status
    $macros->patternUsing('/\b([A-Z][A-Z0-9]+-\d+)\b/', function (array $match, RenderContext $context): string {
        $issue = Issue::findByKey($match[1]);

        return $issue === null ? $match[0] : '['.$issue->key.' · '.$issue->status.'](/admin/r/issues/'.$issue->id.')';
    });
}
```

Or implement `Macro` (`name()`, `expand(MacroCall, RenderContext)`) or
`PatternMacro` (`pattern()`, `replace(array $match, RenderContext)`) and pass
it to `register()` / `pattern()`. `forget($name)` removes a macro, the
built-in ones included.

`MacroCall` carries `name`, `argument` (or `null`), `block`, `raw` (the call
as written), `document` (the whole text, as `{{toc}}` needs) and `expander`
(to expand nested Markdown, as `{{include}}` does). `RenderContext` gives
`page`, `user`, `pages` (a `PageLookup`), `urls`, `access`, `resolve('SPACE/slug')`,
`canView($page)`, `urlOf($page)` and `nested($page)`.

The registry is a singleton shared by all requests and tenants: keep macros
stateless and read per-request data from the context. A macro runs with
your application's trust — check access when it reads data, and keep what
it writes free of raw HTML (the panel shows HTML as text anyway).

## Rendering

```php
$markdown = app(PageRenderer::class)->render($page, $user);            // the current body
$markdown = app(PageRenderer::class)->render($page, $user, $draftBody); // any body
```

The result is Markdown for the panel's renderer (`Layout::markdown()`). The
renderer has no backslash escapes, so data the pack writes into Markdown
(titles in links) is adjusted instead: square brackets in link text become
their full-width forms.
