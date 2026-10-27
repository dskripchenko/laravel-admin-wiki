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

Please report vulnerabilities privately. Use GitHub's private vulnerability
reporting: **Security → Report a vulnerability** on
[github.com/dskripchenko/laravel-admin-wiki](https://github.com/dskripchenko/laravel-admin-wiki/security/advisories/new),
or write to denskrp90@gmail.com. Please include the version, the steps to
reproduce and, if it matters, your `WikiAccess` implementation. Do not open
a public issue for a vulnerability.

You will get an answer within five working days. A confirmed issue is fixed in
a patch release of every supported line, and published as a GitHub security
advisory once the release is out.

## Supported versions

| Version | Supported |
|---|---|
| 0.1.x | ✅ |

## Scope

In scope: access decisions (`WikiAccess`, `PageAccess`, page restrictions),
the screens and their actions, macros, rendering and storage of pages,
versions, proposals, comments, export and import. Out of scope: the panel
core itself, and a host's own implementations of the package's contracts
and macros.
