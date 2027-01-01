# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project
adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.4.0] - 2027-01-01

### Changed
- **The commands of the screens are described in the API reference.** The
  panel's `runMethod` used to say only that `method` is a string. Every command
  of the page and the space screens (publishing, drafts, versions, the tree,
  comments, proposals, reviews, restrictions, templates, labels, favourites and
  watching) now carries its summary and what it reads from `payload`, so the
  reference at `/api/doc` lists them one by one. A test keeps it so:
  `ScreenCommandSchema::undeclared()` is empty for every screen. No behaviour
  changes. The pack requires core `^1.89`.

## [0.3.0] - 2026-12-31

### Added
- **Excerpts of pages for answers.** `Services\PageHelp::passages($question, $user, $limit = 5)`
  gives the pages that hold the words of a question, the best first, each as
  `title`, `text` (the current version as plain text, at most 1200 characters,
  cut around the first word found; no code blocks, comments, macros, images or
  markup) and `url`. The search is by words, not by meaning: words from three
  characters, at most eight, without the common words of English, Russian and
  German; a word in the title counts twice. The access is the one of `hint()`:
  `admin.wiki.view`, `WikiAccess`, restrictions, no archived or trashed pages,
  no first version that waits for review, and an edit that waits is not in the
  text. OpenAPI pages are skipped. At most 10 passages. Used by the mascot 1.5
  to answer a question from the documentation. Documentation in four languages
  (`docs/*/help.md`).

## [0.2.0] - 2026-12-31

### Added
- **Search in the ⌘K palette.** The group "Wiki": pages by title, then by the
  text of the current version (from three characters), five at most. A person
  finds what the screens of the wiki show them (`WikiAccess`, restrictions),
  only approved pages that are not archived or trashed, and only with
  `admin.wiki.view`. `'search' => false` in the config keeps the group out.
- **Help for screens.** `wiki_pages.help_key` (unique): the key of the panel
  screen a page explains (`dashboard`, `r/{slug}`, `screens/{key}`,
  `settings/{slug}`). `Services\PageHelp` assigns a key and gives the card of
  a key (`hint()`: title, first paragraph as plain text, address) and the keys
  a person has a card for (`keys()`); a hidden page and a missing one look the
  same. The page screen gets the action "More → Help for a screen"
  (`setHelpKey`) and shows the key to editors.
- Documentation of both in four languages (`docs/*/help.md`).

### Changed
- Requires `dskripchenko/laravel-admin` ^1.73 (was ^1.61), the first release
  with search providers.

### Upgrade
- Run `php artisan migrate`: one migration adds `wiki_pages.help_key`.

## [0.1.0] - 2026-12-31

First public release.

### Added
- **Spaces and the page tree.** Spaces with a key, name, type (project, team,
  personal, global), description, owner and home page; pages ordered under
  their parents; move (with cycle protection and cross-space moves that carry
  the subtree), copy of a page or a subtree, trash of a whole subtree as one
  batch with restore of that batch, archive flags on pages and spaces.
- **Markdown and OpenAPI pages.** Markdown is stored as Markdown. OpenAPI
  pages hold a YAML or JSON document, checked on save: JSON fully, YAML with
  symfony/yaml when installed, otherwise structurally.
- **Versions.** Every publish appends an immutable version (number, title,
  body, author, message, SHA-256 hash); restore writes a new version with an
  old body. Drafts per user and page.
- **Optimistic concurrency.** An edit names the version it started from; a
  stale edit is merged three-way with the current version, and only
  overlapping changes are refused with both sides and the marked-up merge.
- **Diff.** Own Myers line diff with word-level segments for changed lines,
  returned as structured hunks and as unified text.
- **Macros.** A registry of named (`{{name:arg}}`) and pattern (`GAL-12`)
  macros; built in: `{{toc}}`, `{{children}}`, `{{include:SPACE/slug}}`.
- **Labels, favourites, watches, recently viewed.**
- **Access contract** `WikiAccess` with a SQL scope of visible spaces, and a
  permissive default.
- **Events** for indexers: `PageVersionPublished`, `PageMoved`,
  `PageDeleted`, `PageRestored`, dispatched after commit.
- **Panel.** Space list; wiki home, space, page and diff screens; edit in a
  modal with the core's Markdown (or code) field; publish, save draft,
  restore a version, compare, move, copy, label, archive, trash and restore.
- **Change proposals.** One mechanism for edits suggested by readers
  without the right to edit, by language models and by a git import: the
  proposed body and title against a base version, source (`user`, `llm`,
  `git`), rationale, links, author and status (`open`, `accepted`,
  `rejected`, `superseded`). A new proposal supersedes the open ones of the
  same page, source and author. Accepting publishes as the accepting user,
  merged three-way when the page moved on; a conflict is refused with
  `ProposalConflict` and the proposal stays open. Events
  `ChangeProposalSubmitted`, `ChangeProposalAccepted`,
  `ChangeProposalRejected`. Panel: **Suggest an edit** for readers, a
  **Proposals** tab with diffs, accept and reject for editors.
- **`Access\PageAccess`** — the single access path for a page (WikiAccess
  plus the pack's narrower rules), and the optional `ContributionAccess`
  (`canPropose`, `canComment`) a host may implement next to `WikiAccess`.
- `PageEditor::publish()` takes `keepDraft` to leave the user's draft alone.
- **Inline comments.** Threads anchored to a quote of the page's Markdown
  with prefix, suffix and offset (W3C Web Annotation `TextQuoteSelector`),
  or to the whole page; replies, resolve, reopen. When a version becomes
  current the open threads are found again by their quote (context decides
  between repeats, whitespace may be reflowed) inside the publishing
  transaction; threads whose quote is gone become orphaned and come back if
  it returns. Pure-PHP `Anchoring\QuoteAnchorer`. Events `PageCommentAdded`,
  `CommentThreadResolved`, `CommentsReanchored`. Panel: **Comment**, a
  **Comments** tab with orphaned threads apart, reply, resolve and reopen.
- **Page restrictions.** Per page, optional view and edit lists of subjects
  (`user:<id>`, `group:<name>` through the host's `GroupResolver`); view is
  inherited by descendants (each restricted ancestor must be passed), edit
  is not. Restrictions only narrow `WikiAccess`. Enforced through
  `PageAccess` and `Page::visibleTo()` (a `NOT IN` list of hidden pages):
  screens, the tree (`PageTree::visibleTree()`), child lists, macros,
  favourites and recently viewed. The acting user is kept on a list they
  set; space administrators list and lift restrictions. Event
  `PageRestrictionsChanged` with the affected page ids for search indexes;
  `viewRestrictions()` for storing access with indexed documents.
- **Page templates.** Global or per space, with a title pattern and
  `{{ placeholders }}` (`{{ name | Label }}`), built-ins `{{title}}`,
  `{{date}}`, `{{time}}`, `{{user}}`, `{{space}}`; registered macros are
  left alone. `PageTemplates` service, the **Page templates** resource
  (`admin.wiki.templates.*`) and **From a template** on the space and page
  screens.
- **Review and freshness.** Page status `draft`, `in_review`, `published`,
  `outdated`; per space `review_required`, `review_rule` (`all`/`any`) and
  `freshness_days`. Under review an edit of a published page becomes the
  pending version while the published one stays current; reviewers approve
  or ask for changes; approval publishes it (or, with
  `review.auto_publish` off, waits for `PageReviews::publishApproved()`).
  `wiki:mark-outdated` marks stale pages; a confirmation or a new version
  renews them. Events `PageStatusChanged`, `PageVersionDrafted`,
  `ReviewRequested`, `ReviewVoteCast`, `ReviewCompleted` — no process engine
  required. Panel: status badge, **Review** tab with the pending diff and
  votes, **Send for review**, **Approve**, **Changes needed**, **Withdraw**,
  **Confirm it is current**; unpublished versions are shown to editors and
  reviewers only.
- **Export and import primitives for git.** `Sync\SpaceExport` writes a
  space or a subtree as `.md` / `.yaml` files with YAML front matter
  (title, slug, labels, position, version), `index.md` for pages with
  children; `Sync\GitImport` reads such a directory and turns changed files
  into change proposals with the source `git`, based on the exported
  version. No VCS dependency.
- **A shortcut in the menu of the mascot.** With
  `dskripchenko/laravel-admin-mascot` installed, the pack adds "Wiki" to its
  menu, for the people who hold `admin.wiki.view`. `admin-wiki.mascot_menu` =>
  false keeps it out. The mascot is a `suggest` in `composer.json`, not a
  requirement: without it nothing happens.

[Unreleased]: https://github.com/dskripchenko/laravel-admin-wiki/compare/v0.3.0...HEAD
[0.3.0]: https://github.com/dskripchenko/laravel-admin-wiki/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/dskripchenko/laravel-admin-wiki/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/dskripchenko/laravel-admin-wiki/releases/tag/v0.1.0
