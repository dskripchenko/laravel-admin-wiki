# Review and freshness

Optional, per space, and engine-agnostic: plain services, statuses and
events that a host may drive from its own process engine later.

## Page status

`pages.status` (`PageStatus`) is the projection of a page's process:

| Status | Meaning |
|---|---|
| `draft` | a version nobody approved yet: a new page in a review space, or an edit of a published page waiting to be sent for review (also after "changes needed" or a withdrawal) |
| `in_review` | that version waits for its reviewers |
| `published` | the current version is approved — or the space needs no review |
| `outdated` | nobody published or confirmed the page for longer than the space's freshness period |

```
draft ──submit──▶ in_review ──approve (rule met)──▶ published ──freshness──▶ outdated
  ▲                  │ changes needed / withdraw         ▲                     │ confirm / new version
  └──────────────────┘                                    └─────────────────────┘
```

## Space settings

| Column | |
|---|---|
| `review_required` | edits of published pages wait for approval |
| `review_rule` | `all` (every reviewer approves) or `any` (one is enough); the default for new reviews |
| `freshness_days` | after this many days without a new version or a confirmation a published page becomes `outdated`; null — never |

## Editing under review

In a space with `review_required`:

- a **new page** gets its first version as the current one (there is
  nothing else to show) and status `draft`; approving it publishes it;
- an **edit of a published (or outdated) page** is written as the
  **pending version** (`pages.pending_version_id`); the published version
  stays current and visible to readers. `PageEditor::publish()` returns
  `PublishResult::$pending = true` and dispatches `PageVersionDrafted`,
  not `PageVersionPublished`;
- further edits build on the pending version (concurrent edits are merged
  against it); a new edit supersedes an open review of the previous one;
- accepted [change proposals](proposals.md) and restored versions go
  through the same path;
- approving makes the pending version current: `PageVersionPublished`,
  comments are carried over, `verified_at` starts the freshness period.

Versions newer than the current one were never published: the history
and the diff screen show them only to editors of the page and to the
reviewers of the open review.

## In code

```php
use Dskripchenko\LaravelAdminWiki\Services\PageReviews;

$reviews = app(PageReviews::class);

$review = $reviews->submit($page, $author, ['17', '23'], ReviewRule::All, 'Updated the SLA table');
$reviews->approve($review, $reviewer, 'Looks right');
$reviews->requestChanges($review, $reviewer, 'Cite the contract clause');
$reviews->withdraw($review, $editor);
$reviews->latest($page);           // the review of the pending version, with votes
$reviews->awaiting($user);         // open reviews waiting for this user's vote (a query)
$reviews->publishApproved($review);  // publish an approved review (see auto_publish)
$reviews->markOutdated();          // the freshness sweep; returns the page ids
$reviews->confirmFresh($page, $editor);
```

- Reviewers are user ids. The submitter is never their own reviewer; at
  most 50; each votes once.
- `changes_requested` from any reviewer ends the review and returns the
  page to `draft`.
- `PageEditor::setStatus($page, PageStatus::…)` sets a status directly (a
  signal from outside, an import).

## Driving it from elsewhere

Every transition is an event, after commit:

| Event | |
|---|---|
| `PageStatusChanged` | `page`, `from`, `to`, `userId` — every status move |
| `PageVersionDrafted` | an edit became the pending version |
| `ReviewRequested` | `review` (with `votes`), `userId` |
| `ReviewVoteCast` | `review`, `vote` |
| `ReviewCompleted` | `review` (`approved` or `changes_requested`), `published` |

With `admin-wiki.review.auto_publish` set to `false`, meeting the rule only
completes the review (`ReviewCompleted` with `published = false`); the host
publishes when its own process decides, with `publishApproved()` (refused
when a newer edit replaced the approved version). A "no review" preset is
simply `review_required = false`.

## Freshness

```bash
php artisan wiki:mark-outdated
```

Schedule it daily (per tenant when tables live in tenant schemas). It marks
`outdated` the published, unarchived pages of spaces with `freshness_days`
whose `verified_at` (or, never verified, `updated_at`) is older than that.
A new published version or **Confirm it is current** makes the page
`published` again.

## Panel

- the **Review** badge (status) and a note when a version waits for
  approval or the page is outdated;
- a **Review** tab: the diff from the published to the pending version (for
  editors and reviewers) and the votes;
- **Send for review** (`submitReview`: `reviewers`, `review_rule`,
  `review_message`) for editors of a `draft` page in a review space;
- **Approve** / **Changes needed** (`approveReview`, `requestChanges`:
  `review_note`) for the reviewers of the open review;
- **More → Withdraw from review** (`withdrawReview`) and **Confirm it is
  current** (`confirmFresh`) for editors;
- the edit dialog opens on the pending version for editors;
- space settings in the space list: review, rule, freshness period.
