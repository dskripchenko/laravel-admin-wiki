# 行内评论

评论是锚定在页面文本某一段落上的讨论串，方式类似于
[W3C Web Annotation](https://www.w3.org/TR/annotation-model/#text-quote-selector) 的
`TextQuoteSelector`：**精确引文**、引文**之前**和**之后**的一小段文本（各 32 个码位），
以及引文起始处的**偏移量**。没有引文的讨论串针对的是整个页面。

引文取自页面的 **Markdown 源码**（版本中保存的文本），偏移量以 Unicode 码位计数。

## 将讨论串迁移到新版本

每当某个版本成为当前版本（发布、合并、恢复、接受修改建议或审核通过）时，
所有带引文的未解决讨论串都会在同一个事务中重新定位：

1. 精确引文的每一次出现都是候选位置；如果一个都没有，则放宽空白字符后再次尝试匹配引文（适用于重新排版的段落）；
2. 候选位置按以下得分排序：记住的前缀有多少恰好在其之前结束，加上记住的后缀有多少恰好在其之后开始；
   得分相同时，选择离记住的偏移量最近的那个；
3. 找到——讨论串移动到该位置，并刷新其上下文；未找到——讨论串成为**孤立**状态。
   它保留最后一次的引文和上下文，并在之后的每个版本中重新尝试，因此恢复旧文本后它会重新出现。

已解决的讨论串不会被迁移；重新打开时会在当前版本中重新定位。这部分逻辑位于
`Anchoring\QuoteAnchorer`，这是一个纯 PHP 类，不依赖数据库或框架：

```php
$anchorer = new QuoteAnchorer();
$selector = $anchorer->describe($text, $start, $end);          // a range → selector
$selector = $anchorer->select($text, 'the migrations', near: 120); // a typed quote → selector, or null
$match    = $anchorer->locate($newText, $selector);              // AnchorMatch (start, end, quote, exact, candidates, selector) or null
```

## 在代码中使用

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

- 引文必须能在当前版本中找到，否则会拒绝创建讨论串；若出现多次，则由给定的前缀/后缀和 `near` 决定。
- 已解决的讨论串在重新打开之前不能回复。
- `threads()` 还会补上尚未针对当前版本检查过的讨论串（例如在 `PageEditor` 之外写入的版本）。

`PageComment`（`wiki_page_comments`）：`page_id`、`parent_id`（回复）、
`version_id`（上次检查锚点所针对的版本）、`author_id`、`body`、`quote`、`prefix`、`suffix`、
`offset_start`、`offset_end`、`anchor_status`（`anchored`、`orphaned`、`page`）、
`resolved_at`、`resolved_by`。

## 访问权限

发表评论需要用户已登录且有权查看该页面；可以通过 `ContributionAccess::canComment()` 进一步收紧
（[访问控制](access.md#修改建议与评论)）。解决和重新打开：讨论串的作者或该页面的编辑者。

## 面板

- **Comment**（命令栏，`addComment`）：引文字段——粘贴页面中的一段文字；留空表示针对整个页面——以及评论内容。
- **Comments (N)** 选项卡：按文本顺序列出已锚定的讨论串及其引文、针对整个页面的讨论串、
  单独列出的**孤立**讨论串，以及已解决的讨论串。
- **More → Reply in a discussion / Resolve / Reopen**（`replyComment`、
  `resolveComment`、`reopenComment`；`thread_id`）。

状态：`comments`，包含 `anchored`、`page`、`orphaned`、`resolved` 几组；
每个讨论串有 `id`、`quote`、`start`、`end`、`status`、`author`、`created_at`、
`body`、`resolved_at`、`replies`。

**尚未支持：**在渲染后的页面中选择文本范围，以及高亮已锚定的段落。这需要在面板的 Markdown
渲染器和 wysiwyg 编辑器中实现范围装饰，以及从渲染文本到 Markdown 源码的映射；
选择器和 `startAt()` 已为此做好准备。

## 事件

`PageCommentAdded`（`comment`）、`CommentThreadResolved`（`thread`、`resolved`、`userId`）、
`CommentsReanchored`（`page`、`version`、`anchoredIds`、`orphanedIds`）——均在提交后触发。
