# Inline comments

Comments are threads anchored to a passage of the page's text, in the
manner of a [W3C Web Annotation](https://www.w3.org/TR/annotation-model/#text-quote-selector)
`TextQuoteSelector`: the **exact quote**, a little text **before** and
**after** it (32 code points each), and the **offset** where it started.
A thread without a quote is about the page as a whole.

Quotes are taken from the page's **Markdown source** (the text stored in
the version), and offsets count Unicode code points.

## Carrying threads to new versions

Whenever a version becomes current (publish, merge, restore, an accepted
proposal or an approved review), every open quoted thread is looked up
again, inside the same transaction:

1. every occurrence of the exact quote is a candidate; when there is none,
   the quote is tried with its whitespace relaxed (a reflowed paragraph);
2. candidates are ranked by how much of the remembered prefix ends right
   before them plus how much of the remembered suffix starts right after
   them; a tie goes to the one nearest the remembered offset;
3. found — the thread moves there and its context is refreshed; not found —
   the thread is **orphaned**. It keeps its last quote and context and is
   tried again with every later version, so restoring the old text brings
   it back.

Resolved threads are not carried; reopening one looks it up in the current
version. The logic is `Anchoring\QuoteAnchorer`, a pure-PHP class with no
database or framework dependency:

```php
$anchorer = new QuoteAnchorer();
$selector = $anchorer->describe($text, $start, $end);          // a range → selector
$selector = $anchorer->select($text, 'the migrations', near: 120); // a typed quote → selector, or null
$match    = $anchorer->locate($newText, $selector);              // AnchorMatch (start, end, quote, exact, candidates, selector) or null
```

## In code

```php
use Dskripchenko\LaravelAdminWiki\Services\CommentThreads;

$comments = app(CommentThreads::class);

$thread = $comments->start($page, $user, 'Which migrations?', quote: 'the migrations', prefix: 'Run ');
$thread = $comments->startAt($page, $user, 'Why?', start: 120, end: 134);   // a range of the Markdown
$thread = $comments->start($page, $user, 'Is this page still current?');    // the whole page
$comments->reply($thread, $user, 'All pending ones.');                    // a reply to a reply joins the thread
$comments->resolve($thread, $user);
$comments->reopen($thread, $user);

$comments->threads($page);   // ['anchored' => [...], 'page' => [...], 'orphaned' => [...], 'resolved' => [...]]
```

- A quote must be found in the current version, otherwise the thread is
  refused; with several occurrences, the given prefix/suffix and `near`
  choose.
- A resolved thread takes no replies until it is reopened.
- `threads()` also catches up threads that were not yet checked against the
  current version (a version written outside `PageEditor`).

`PageComment` (`wiki_page_comments`): `page_id`, `parent_id` (replies),
`version_id` (the version the anchor was last checked against), `author_id`,
`body`, `quote`, `prefix`, `suffix`, `offset_start`, `offset_end`,
`anchor_status` (`anchored`, `orphaned`, `page`), `resolved_at`,
`resolved_by`.

## Access

Commenting needs a signed-in user who may view the page; narrow it with
`ContributionAccess::canComment()` ([Access](access.md#proposals-and-comments)).
Resolving and reopening: the thread's author or an editor of the page.

## Panel

- **Comment** (command bar, `addComment`): a quote field — paste a passage
  of the page; empty for the whole page — and the comment.
- **Comments (N)** tab: the anchored threads in text order with their quote,
  the whole-page ones, the **orphaned** ones apart, and the resolved ones.
- **More → Reply in a discussion / Resolve / Reopen** (`replyComment`,
  `resolveComment`, `reopenComment`; `thread_id`).

State: `comments` with the groups `anchored`, `page`, `orphaned`, `resolved`;
each thread has `id`, `quote`, `start`, `end`, `status`, `author`,
`created_at`, `body`, `resolved_at`, `replies`.

**Not yet:** selecting a range in the rendered page and highlighting the
anchored passages. That needs range decorations in the panel's Markdown
renderer and in the wysiwyg editor, and a mapping from the rendered text to
the Markdown source; the selector and `startAt()` are ready for it.

## Events

`PageCommentAdded` (`comment`), `CommentThreadResolved` (`thread`,
`resolved`, `userId`), `CommentsReanchored` (`page`, `version`,
`anchoredIds`, `orphanedIds`) — all after commit.
