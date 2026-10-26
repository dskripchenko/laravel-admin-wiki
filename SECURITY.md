# Security policy

Wiki pages are written by many people and read by others, and macros pull
content from other pages. The pack is built so that neither a page nor a
macro widens what a reader may see or do.

## What is guaranteed

- **Access is decided in SQL.** Lists, the page screen, `{{include}}` and
  `{{children:…}}` go through the host's `WikiAccess`; spaces a user may not
  see are filtered out by the query itself, and a page from such a space is
  reported as "not found", the same as a missing one.
- **Every change is checked twice.** A screen method that changes anything
  checks the panel permission (`admin.wiki.edit` / `admin.wiki.manage`) and
  `WikiAccess::canEdit()` / `canAdminister()` itself — it does not rely on
  the action that calls it being hidden.
- **Content stays text.** Pages are stored as Markdown (or an OpenAPI
  document), never as HTML. The panel's renderer escapes HTML before
  producing markup and only allows http(s), `mailto:`, relative and anchor
  links. Titles and other data written into generated Markdown are
  stripped of what could change its structure.
- **Versions are immutable.** A version row cannot be updated through the
  model; a restore writes a new version.
- **Host macros are the host's code.** A macro registered by the host runs
  with the host's trust: escape what it writes, and check access itself when
  it reads data.

## Reporting a vulnerability

Please report security issues privately to the author through GitHub's
"Report a vulnerability" on the repository, not in public issues.
