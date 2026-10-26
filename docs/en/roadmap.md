# Roadmap

Version 0.1 covers the first milestone: spaces and the tree, Markdown and
OpenAPI pages, versions and diffs, drafts, merge of concurrent edits,
macros, labels, favourites, watches and the access contract.

Planned next:

- **Inline comments** — anchored to a quote with prefix/suffix and offset
  (as in W3C Web Annotation), carried to new versions by finding the quote,
  "orphaned" when it is gone.
- **Approval workflow** — draft → review → published → outdated, on
  `dskripchenko/process-engine`, with a "no approval" preset; the published
  version stays visible while a new one is under review.
- **Git synchronisation** — a space or subtree bound to a repository
  directory, with the direction set per binding (panel is master / git is
  master), frontmatter for title, labels and owner.
- **Change proposals** — suggested edits from readers, from git and from
  language models, shown as a diff with the rationale; accepting one
  publishes a version on behalf of the person who accepted it.
- **OpenAPI diff by operation** — added, removed and changed operations on
  top of the text diff.
- **Real-time co-editing** (CRDT) and presence.
- **Export** of a page or a space.
- **Panel**: a diff component and a drag-and-drop page tree in the UI kit,
  timed autosave of drafts, a conflict resolution screen.
