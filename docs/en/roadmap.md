# Roadmap

Version 0.1 covers spaces and the tree, Markdown and OpenAPI pages,
versions and diffs, drafts, merge of concurrent edits, macros, labels,
favourites, watches and the access contract — and, on top of them, change
proposals, inline comments, page restrictions, templates, review and
freshness, and export/import primitives for git.

Version 0.2 adds search in the ⌘K palette and pages as help for screens of the panel.

Planned next:

- **Git synchronisation** on top of the export/import primitives — a space
  or subtree bound to a repository directory, the direction set per binding
  (panel is master / git is master), owner in the front matter, labels and
  new pages from git, removed files.
- **Inline comments in the UI** — selecting a passage in the rendered page
  and highlighting anchored ones (range decorations in the renderer and the
  wysiwyg editor, a map from rendered text to the Markdown source).
- **Reviewer groups** — reviewers named by group, and reviewer pickers
  instead of ids.
- **OpenAPI diff by operation** — added, removed and changed operations on
  top of the text diff.
- **Real-time co-editing** (CRDT) and presence.
- **Export** of a page or a space to PDF/DOCX.
- **Panel**: a diff component and a drag-and-drop page tree in the UI kit,
  timed autosave of drafts, a conflict resolution screen, user pickers for
  restriction lists.
