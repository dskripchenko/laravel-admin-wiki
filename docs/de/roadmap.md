# Roadmap

Version 0.1 umfasst Bereiche und den Baum, Markdown- und OpenAPI-Seiten,
Versionen und Diffs, Entwürfe, die Zusammenführung gleichzeitiger
Bearbeitungen, Makros, Labels, Favoriten, Beobachtungen und den
Zugriffsvertrag — und darauf aufbauend Änderungsvorschläge,
Inline-Kommentare, Seiteneinschränkungen, Vorlagen, Prüfung und Aktualität
sowie Export-/Import-Primitive für Git.

Version 0.2 ergänzt die Suche in der ⌘K-Palette und Seiten als Hilfe für Bildschirme des Panels.

Als Nächstes geplant:

- **Git-Synchronisation** auf Basis der Export-/Import-Primitive — ein
  Bereich oder Teilbaum, an ein Repository-Verzeichnis gebunden, die
  Richtung pro Bindung festgelegt (das Panel ist führend / Git ist führend),
  Eigentümer im Front Matter, Labels und neue Seiten aus Git, entfernte
  Dateien.
- **Inline-Kommentare in der Oberfläche** — Markieren einer Passage in der
  gerenderten Seite und Hervorheben verankerter Passagen
  (Bereichsdekorationen im Renderer und im WYSIWYG-Editor, eine Zuordnung
  vom gerenderten Text zur Markdown-Quelle).
- **Prüfergruppen** — Prüfer, die über eine Gruppe benannt werden, und
  Prüferauswahl statt IDs.
- **OpenAPI-Diff nach Operation** — hinzugefügte, entfernte und geänderte
  Operationen zusätzlich zum Text-Diff.
- **Gemeinsames Bearbeiten in Echtzeit** (CRDT) und Anwesenheitsanzeige.
- **Export** einer Seite oder eines Bereichs nach PDF/DOCX.
- **Panel**: eine Diff-Komponente und ein Seitenbaum mit Drag-and-drop im
  UI-Kit, zeitgesteuertes automatisches Speichern von Entwürfen, ein
  Bildschirm zur Konfliktauflösung, Benutzerauswahl für
  Einschränkungslisten.
