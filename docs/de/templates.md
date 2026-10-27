# Seitenvorlagen

Eine Vorlage ist ein Titelmuster und ein Inhalt mit Platzhaltern der Form `{{ placeholders }}`,
entweder **global** (für jeden Bereich) oder **für einen Bereich**. Beim
Anlegen einer Seite daraus werden die Platzhalter in einem kleinen Formular
abgefragt.

```markdown
# {{ customer | Customer name }} — {{title}}

Date: {{date}} · Facilitator: {{user}}

{{toc}}

## Decisions
{{ decisions | What was decided }}
```

- `{{ name }}` — ein Formularfeld mit der Beschriftung `name`;
  `{{ name | Label }}` — mit der Beschriftung `Label`. Ein Name ist ein
  Buchstabe oder `_`, gefolgt von Buchstaben, Ziffern und `_`; derselbe Name
  darf mehrfach vorkommen.
- **Ohne Formular gefüllt:** `{{title}}` (der Titel der neuen Seite),
  `{{date}}` (`Y-m-d`), `{{time}}` (`H:i`), `{{user}}` (der Name des
  Erstellers) und `{{space}}` (der Bereichsschlüssel).
- **Makros sind keine Platzhalter:** In der Makro-Registry registrierte
  Namen (`{{toc}}`, `{{children}}`, Ihre eigenen) bleiben für den Renderer im
  Inhalt.
- Ein leer gelassener Platzhalter wird zu leerem Text; Werte werden
  unverändert eingefügt (Markdown).
- Das **Titelmuster** (`title`, standardmäßig `{{title}}`) wird verwendet,
  wenn der Benutzer den Titel leer lässt; ist auch dessen Ergebnis leer,
  wird der Name der Vorlage zum Titel.
- Eine OpenAPI-Vorlage wird nach dem Füllen validiert, wie jede Seite.

## Im Code

```php
use Dskripchenko\LaravelAdminWiki\Services\PageTemplates;

$templates = app(PageTemplates::class);

$template = $templates->create($space /* null: global */, 'Meeting notes', $body, title: 'Meeting {{date}}');
$templates->available($space);       // globale + die eigenen des Bereichs, nach Name
$templates->placeholders($template); // [['name' => 'customer', 'label' => 'Customer name'], …]
$templates->fill($template, ['customer' => 'ACME'], title: null, space: $space, user: $user);   // ['title' => …, 'body' => …]
$page = $templates->createPage($template, $space, ['customer' => 'ACME'], parent: $parentPage, user: $user);
```

Die Nachricht der ersten Version nennt die Vorlage.

`PageTemplate` (`wiki_templates`): `space_id` (null: global), `name`,
`description`, `kind`, `title`, `body`, `created_by`.

## Panel

- **Wiki → Seitenvorlagen** (Ressource `wiki-templates`, Berechtigungen
  `admin.wiki.templates.{view,create,update,delete}`): globale Vorlagen und
  die der sichtbaren Bereiche. Das Speichern der Vorlage eines Bereichs
  erfordert `canAdminister` für diesen Bereich; eine globale erfordert
  `admin.wiki.manage`. Das Löschen wird allein durch
  `admin.wiki.templates.delete` geregelt.
- **Aus einer Vorlage** auf dem Bereichsbildschirm (mit Auswahl der
  übergeordneten Seite) und auf dem Seitenbildschirm (die neue Seite kommt
  darunter): ein Dialog pro verfügbarer Vorlage — Titel und Platzhalter.
  Methode `createFromTemplate` (`template_id`, `template_title`,
  `template_parent`, `tpl_<name>`).
