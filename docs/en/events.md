# Events

The pack dispatches events for search indexers, notifications and audit.
All of them implement `ShouldDispatchAfterCommit`: inside a transaction
(a host's request-wide transaction included) listeners run only after it
commits, and never for work that was rolled back.

| Event | When | Payload |
|---|---|---|
| `PageVersionPublished` | a version became current: a page was created, published, restored, copied, or a pending version was approved | `page`, `version`, `userId` |
| `PageVersionDrafted` | under [review](review.md), an edit became the pending version (the published one stays current) | `page`, `version`, `userId` |
| `PageStatusChanged` | the page's status moved (`draft`, `in_review`, `published`, `outdated`) | `page`, `from`, `to`, `userId` |
| `ReviewRequested` / `ReviewVoteCast` / `ReviewCompleted` | a review was requested, voted on, completed | `review` (+ `vote`, `published`) |
| `PageMoved` | a page got a new parent, position or space | `page`, `fromSpaceId`, `fromParentId`, `pageIds` (the page and all its descendants), `userId` |
| `PageDeleted` | a page and its subtree went to the trash | `page`, `pageIds`, `userId` |
| `PageRestored` | a trash batch came back | `page` (the batch root), `pageIds`, `userId` |
| `ChangeProposalSubmitted` | a [change proposal](proposals.md) was recorded | `proposal`, `supersededIds` |
| `ChangeProposalAccepted` | a proposal was published | `proposal`, `version`, `userId` |
| `ChangeProposalRejected` | a proposal was declined | `proposal`, `userId` |
| `PageRestrictionsChanged` | a page's [view or edit restriction](restrictions.md) changed | `page`, `type`, `subjects`, `pageIds` (the page and, for view, its descendants), `userId` |
| `PageCommentAdded` | an [inline comment](comments.md) thread was started or replied to | `comment` |
| `CommentThreadResolved` | a thread was resolved (`resolved` true) or reopened | `thread`, `resolved`, `userId` |
| `CommentsReanchored` | open threads were carried to a new current version | `page`, `version`, `anchoredIds`, `orphanedIds` |

Namespace: `Dskripchenko\LaravelAdminWiki\Events`.

An indexer typically:

```php
Event::listen(PageVersionPublished::class, fn ($e) => SearchIndex::upsert($e->page, $e->version));
Event::listen(PageMoved::class, fn ($e) => SearchIndex::reindex($e->pageIds));      // breadcrumbs and space changed
Event::listen(PageDeleted::class, fn ($e) => SearchIndex::remove($e->pageIds));
Event::listen(PageRestored::class, fn ($e) => SearchIndex::reindex($e->pageIds));
```

Archiving, labels, favourites and watches dispatch no events in this
version. To notify watchers, listen to `PageVersionPublished` and ask
`Engagement::watcherIds($event->page)`.
