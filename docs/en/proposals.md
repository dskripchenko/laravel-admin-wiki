# Change proposals

One mechanism for edits that are not published directly:

- a reader without the right to edit suggests an edit in the panel;
- a language model suggests bringing a page up to date;
- a git import brings a changed file in (see [Export and import](git.md)).

A proposal holds a **whole new body** (and title) of a page, the version it
was written against, its source, a rationale and links backing it. An
editor sees it as a diff and accepts or rejects it. Accepting publishes a
new version **as the accepting user**, with the proposal and its source in
the version message.

## Model

`ChangeProposal` (`wiki_change_proposals`):

| Field | |
|---|---|
| `page_id`, `base_version_id` | the page and the version the body was written against |
| `title`, `body` | the proposed state |
| `source` | `user`, `llm` or `git` (`ProposalSource`) |
| `rationale`, `links` | why, and where from (a list of URLs or references, up to 20) |
| `reference` | for automated proposals: a file path and commit, a run id |
| `author_id` | the proposer; `null` for an automated one |
| `status` | `open`, `accepted`, `rejected`, `superseded` (`ProposalStatus`) |
| `decided_by`, `decided_at`, `decision_note` | who decided, when, and why |
| `version_id` | the version written on acceptance |
| `superseded_by` | the proposal that replaced this one |

## In code

```php
use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;

$proposals = app(ChangeProposals::class);

$proposal = $proposals->propose(
    $page,
    $newBody,
    ProposalSource::Llm,
    author: null,
    rationale: 'The endpoint was renamed in v2.3',
    links: ['https://git.example.com/api/-/merge_requests/42'],
    baseVersionId: $versionTheModelRead,   // null: the current version
    reference: 'run:7f3a',
);

$proposals->diff($proposal);      // DiffResult: base version → proposal
$proposals->preview($proposal);   // MergeResult with the current version, or null when written for it
$proposals->accept($proposal, $editor, note: 'Thanks');   // PublishResult
$proposals->reject($proposal, $editor, note: 'Not accurate');
$proposals->open($page);          // open proposals, oldest first
```

- A proposal that changes neither body nor title is refused; the body is
  validated like a published one (size, UTF-8, OpenAPI).
- **Supersede.** A new proposal replaces the open proposals of the same
  page, source and author: a corrected suggestion or a repeated import does
  not pile up. The replaced ones get `superseded` and `superseded_by`.
- **Accept** publishes through `PageEditor::publish()` with the proposal's
  base version. When the page moved on since, the change is merged
  three-way with the current version; a clean merge publishes, a conflict
  throws `ProposalConflict` (a `WikiException` carrying the `EditConflict`)
  and the proposal **stays open**. The accepting user's own draft of the
  page is left alone. The version message reads
  `Accepted proposal #12 (source: llm): <first line of the rationale>`.
  On a page under [review](review.md) the version waits for approval like
  any other edit.
- Accept and reject lock the proposal row: two editors deciding at once do
  not both publish it; the second gets "already decided".

The service checks no access; the caller decides (the panel does, below).

## Who may propose

Viewing the page (space and [restrictions](restrictions.md)) and being
signed in is required. By default that is enough. To decide yourself,
implement the optional `ContributionAccess` on your `WikiAccess` class —
see [Access](access.md#proposals-and-comments).

Deciding needs the `admin.wiki.edit` permission and `canEdit` of the page.

## Panel

- **Suggest an edit** (command bar, method `proposeChange`) — shown to
  those who may view and propose but not edit. Title, body (the same
  editor as editing), "why this should change", links. The base version is
  the one the reader saw (`current_version_id` in the state).
- **Proposals (N)** tab — one section per open proposal: source, author,
  date, rationale, links, whether it applies to the current version,
  merges cleanly or conflicts, and the unified diff.
- **More → Accept a proposal / Reject a proposal** (`acceptProposal`,
  `rejectProposal`; `proposal_id`, `decision_note`) — for editors. A
  conflicting proposal answers 422 with the reason.

State: `proposals` — `id`, `source`, `title`, `author`, `created_at`,
`rationale`, `links`, `reference`, `base_version`, `applies`
(`current|merges|conflicts`), `added`, `removed`, `unified`.

## Events

`ChangeProposalSubmitted` (`proposal`, `supersededIds`),
`ChangeProposalAccepted` (`proposal`, `version`, `userId`),
`ChangeProposalRejected` (`proposal`, `userId`) — all after commit.
