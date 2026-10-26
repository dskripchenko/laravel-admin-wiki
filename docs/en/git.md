# Export and import (git primitives)

Two services that a git synchronisation is built from, with no VCS
dependency: checking out, committing and opening merge requests is the
caller's job (Galley does it with its own VCS package).

## Layout

```
getting-started.md          a page without children
guides/index.md             a page with children…
guides/deploy.md            …and its children inside its directory
guides/api.yaml             an OpenAPI page (a JSON body is valid YAML)
```

Every file starts with YAML front matter, then the page body byte for byte:

```markdown
---
title: "Deploy"
slug: "deploy"
labels: ["ops", "runbook"]
position: 0
version: 7
---
# Deploy
…
```

`position` is the order among siblings; `version` is the version the file
was exported from. OpenAPI files carry the same front matter block before
the spec (strip it before handing the file to OpenAPI tools, or keep them
in the wiki only).

The front matter is a small YAML subset (`Sync\FrontMatter`): quoted and
bare scalars, flow (`[a, b]`) and block (`- a`) lists, comments. No YAML
library is needed.

## Export

```php
use Dskripchenko\LaravelAdminWiki\Sync\SpaceExport;

$export = app(SpaceExport::class);

$files = $export->files($space);                                // ['guides/index.md' => '---…', …]
$paths = $export->export($space, '/tmp/checkout/docs');          // writes, returns the paths
$paths = $export->export($space, $dir, root: $guidesPage);       // a subtree
$paths = $export->export($space, $dir, viewer: $serviceAccount); // without pages its restrictions hide
```

Trashed pages are not exported. Files of pages that no longer exist are not
removed: export into a clean directory, or let the VCS report removals.

## Import

```php
use Dskripchenko\LaravelAdminWiki\Sync\GitImport;

$result = app(GitImport::class)->import($space, '/tmp/checkout/docs', reference: $commitSha);

$result->proposed;   // ['guides/deploy.md' => ChangeProposal, …]
$result->unchanged;  // files equal to their page (or to the version they were exported from)
$result->unmatched;  // files whose slug has no page in the space
$result->failed;     // ['guides/api.yaml' => 'reason', …]
```

- A file finds its page by the front matter `slug`, otherwise by its name
  (`deploy.md` → `deploy`, `guides/index.md` → `guides`).
- A changed file becomes a [change proposal](proposals.md) with source
  `git`, reference `path@commit` and its front matter `title`. Its base is
  the exported `version`, so accepting it merges three-way with what was
  edited in the panel since; a conflict is refused on acceptance.
- A repeated import supersedes the previous open git proposal of the page.
- Labels and positions in the files are not imported; new files do not
  create pages (they are reported as `unmatched`).
- Hidden files and directories (`.git/…`) and symbolic links are skipped;
  `importFiles($space, [$path => $content])` takes the files directly.
