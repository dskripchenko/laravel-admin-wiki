# Panel screens

All screens need `admin.wiki.view`. Actions that change something also need
`admin.wiki.edit` (spaces: `admin.wiki.manage`) and are checked against
your [`WikiAccess`](access.md) inside the method as well, so hiding a
button is never the only protection.

Links between screens are built by `PageUrlGenerator` (default
`PanelUrls`, under `config('admin.path')`); bind your own to point them
elsewhere.

## Wiki — `/screens/wiki`

In the sidebar. Tabs: the visible spaces, your favourites, recently viewed
pages. State: `spaces`, `favourites`, `recent`.

## Spaces — resource `wiki-spaces`

The list of visible spaces with key, name, type and archive date; the key
links to the space screen. Create (the key is validated and upper-cased,
the creator becomes the owner), edit name, type, description and the
[review](review.md) settings: review required, rule, freshness period.

## Page templates — resource `wiki-templates`

Global templates and those of the visible spaces; see
[templates](templates.md).

## Space — `/screens/wiki-space?space=KEY`

Key, type, owner, page count, status, the description, then tabs:

- **Pages** — the tree as a nested list of links (home and archived pages
  marked);
- **Trash** — what was trashed, one row per batch.

Actions: **New page** (title, kind, parent), **From a template**
([templates](templates.md), `createFromTemplate`), **Restore from trash**,
**Watch**, **Archive** and **Lift a page's restrictions**
(`liftRestrictions`; both `manage` + `canAdminister`). Administrators also
get a **Page restrictions** tab listing the restricted pages.

Pages hidden from the user by [restrictions](restrictions.md) are left out
of the tree, the page count and the trash.

State: `space_id`, `key`, `name`, `type`, `owner`, `status`, `pages`,
`watching`, `trash`.

## Page — `/screens/wiki-page?space=KEY&slug=…`

Without `slug` the space's home page opens. Opening the page records it in
"recently viewed".

- breadcrumbs (space / ancestors / page);
- version, date, author, labels, status, your draft, the help key (editors only);
- tabs: **Page** (rendered, with a table of contents), **Child pages**,
  **History** (each version links to its changes), **Comments** (inline
  threads, orphaned ones apart), **Proposals** (open change proposals with
  their diffs).

Actions:

| Action | Method | |
|---|---|---|
| Edit | opens the `wiki-edit` modal | title, body (the core's `Markdown` field; `Code` with YAML for OpenAPI pages), message; footer: **Save draft** (`saveDraft`), **Publish** (`publish`) |
| New child page | `createChild` | |
| From a template | `createFromTemplate` | a child page from a [template](templates.md) |
| Add to favourites / Watch | `toggleFavourite`, `toggleWatch` | |
| Suggest an edit | `proposeChange` | for readers who may not edit; see [proposals](proposals.md) |
| Comment | `addComment` | `comment_quote` (empty: the whole page), `comment_body`; see [comments](comments.md) |
| Send for review | `submitReview` | `reviewers`, `review_rule`, `review_message`; see [review](review.md) |
| Approve / Changes needed | `approveReview`, `requestChanges` | reviewers; `review_note` |
| More → Withdraw from review / Confirm it is current | `withdrawReview`, `confirmFresh` | editors |
| More → Restrictions | `setRestrictions` | `view_subjects`, `edit_subjects`; see [restrictions](restrictions.md) |
| More → Reply / Resolve / Reopen a discussion | `replyComment`, `resolveComment`, `reopenComment` | `thread_id`, `reply_body` |
| More → Accept / Reject a proposal | `acceptProposal`, `rejectProposal` | editors; `proposal_id`, `decision_note` |
| More → Compare versions | `compare` | redirects to the diff screen |
| More → Restore a version | `restoreVersion` | |
| More → Move / Copy | `move`, `copy` | destination: a space root (`space:KEY`) or a page (`page:ID`); move takes a position among siblings, copy a title and "with child pages" |
| More → Labels | `setLabels` | |
| More → Help for a screen | `setHelpKey` | editors; `help_key`; see [search and help](help.md) |
| More → Archive | `toggleArchive` | |
| More → Discard draft | `discardDraft` | |
| More → Move to trash | `trash` | the page with its subtree; redirects to the space |

`publish` takes `page_id`, `body`, `edit_title`, `message` and
`base_version_id` (the screen state carries them). A stale but mergeable
edit is published with `extra.merged = true`; a conflicting one answers
`409`:

```json
{
  "success": false,
  "payload": {
    "errorKey": "edit_conflict",
    "message": "The page changed while you were editing it. …",
    "conflict": {
      "page_id": 5, "base_version": 3, "current_version": 4, "current_version_id": 17,
      "base": "…", "theirs": "…", "ours": "…",
      "merge": {"clean": false, "text": "… <<<<<<< your edit …", "conflicts": [{"base": "…", "ours": "…", "theirs": "…"}]}
    }
  }
}
```

and the user's draft now holds the marked-up merge, based on the current
version: reopening the editor shows it.

State: `page_id`, `space`, `slug`, `title`, `kind`, `version`, `updated_at`,
`author`, `status`, `labels`, `help_key`, `favourite`, `watching`, `has_draft`,
`draft_saved_at`, `edit_title`, `body`, `base_version_id`, `message`,
`children`, `versions`, `current_version_id`, `proposals`, `comments`,
`restrictions` (`view`, `edit`, `inherited`), `page_status`, `review_required`,
`pending_version`, `review` (`id`, `status`, `rule`, `votes`). Under review
the edit dialog (`body`, `edit_title`, `base_version_id`) starts from the
pending version for editors.

## Diff — `/screens/wiki-diff?space=KEY&slug=…&from=N&to=M`

A summary, the titles of both versions and the unified diff in a code block.
The state carries the structured result for a richer view: `added`,
`removed`, `hunks` (lines with word `segments`), `unified`.

## A shortcut in the menu of the mascot

With `dskripchenko/laravel-admin-mascot` installed, the pack adds "Wiki" to the
menu that opens when a person clicks the mascot. Only people who hold
`admin.wiki.view` see the item, and it leads to `/{admin.path}/screens/wiki`, so
it follows the path you gave the panel (a panel mounted at the root included).
The mascot is a suggestion in `composer.json`, not a requirement: without it
nothing changes. Set `'mascot_menu' => false` in `config/admin-wiki.php` to keep
the item out.

## Known limits of the panel integration

- **No diff component in the panel yet** — the diff is shown as unified
  text; the structured hunks are in the state for one.
- **The tree is a list of links.** The core's tree view serves a whole
  hierarchical resource ordered by label; it cannot be scoped to one space
  by the page address or ordered by position, and has no drag and drop.
  Reordering is done with **Move** and a position.
- **No timed autosave.** Screens have no client-side timer; drafts are saved
  with **Save draft** (or by your own client calling `saveDraft`).
- **Comments take the quote as text.** Selecting a passage in the rendered
  page and highlighting anchored passages need range decorations in the
  renderer and the wysiwyg editor.
- **No presence / soft locks.** Concurrent edits are handled at publish time
  by the merge.
