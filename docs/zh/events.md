# 事件

本扩展包会派发事件，供搜索索引、通知和审计使用。所有事件都实现了 `ShouldDispatchAfterCommit`：
在事务内部（包括宿主应用覆盖整个请求的事务），监听器只会在事务提交后运行，已回滚的操作则永远不会触发监听器。

| 事件 | 触发时机 | 负载 |
|---|---|---|
| `PageVersionPublished` | 某个版本成为当前版本：页面被创建、发布、恢复、复制，或待审核版本获得批准 | `page`、`version`、`userId` |
| `PageVersionDrafted` | 在[审核](review.md)模式下，一次编辑成为待审核版本（已发布版本仍为当前版本） | `page`、`version`、`userId` |
| `PageStatusChanged` | 页面状态发生变化（`draft`、`in_review`、`published`、`outdated`） | `page`、`from`、`to`、`userId` |
| `ReviewRequested` / `ReviewVoteCast` / `ReviewCompleted` | 发起审核、投票、审核完成 | `review`（+ `vote`、`published`） |
| `PageMoved` | 页面的父页面、位置或空间发生变化 | `page`、`fromSpaceId`、`fromParentId`、`pageIds`（该页面及其所有后代）、`userId` |
| `PageDeleted` | 页面及其子树被移入回收站 | `page`、`pageIds`、`userId` |
| `PageRestored` | 回收站中的一批页面被恢复 | `page`（该批次的根页面）、`pageIds`、`userId` |
| `ChangeProposalSubmitted` | 记录了一条[修改建议](proposals.md) | `proposal`、`supersededIds` |
| `ChangeProposalAccepted` | 修改建议被发布 | `proposal`、`version`、`userId` |
| `ChangeProposalRejected` | 修改建议被拒绝 | `proposal`、`userId` |
| `PageRestrictionsChanged` | 页面的[查看或编辑限制](restrictions.md)发生变化 | `page`、`type`、`subjects`、`pageIds`（该页面，对于查看限制还包括其后代）、`userId` |
| `PageCommentAdded` | 新建了[行内评论](comments.md)讨论串或进行了回复 | `comment` |
| `CommentThreadResolved` | 讨论串被解决（`resolved` 为 true）或重新打开 | `thread`、`resolved`、`userId` |
| `CommentsReanchored` | 未解决的讨论串被迁移到新的当前版本 | `page`、`version`、`anchoredIds`、`orphanedIds` |

命名空间：`Dskripchenko\LaravelAdminWiki\Events`。

一个典型的索引器：

```php
Event::listen(PageVersionPublished::class, fn ($e) => SearchIndex::upsert($e->page, $e->version));
Event::listen(PageMoved::class, fn ($e) => SearchIndex::reindex($e->pageIds));      // breadcrumbs and space changed
Event::listen(PageDeleted::class, fn ($e) => SearchIndex::remove($e->pageIds));
Event::listen(PageRestored::class, fn ($e) => SearchIndex::reindex($e->pageIds));
```

在此版本中，归档、标签、收藏和关注不会派发事件。若要通知关注者，请监听 `PageVersionPublished`
并调用 `Engagement::watcherIds($event->page)`。
