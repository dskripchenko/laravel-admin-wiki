# 核心概念

## 空间

空间用于组织页面，同时也是访问控制的单位。

| 字段 | |
|---|---|
| `key` | 大写，以拉丁字母开头，后接字母和数字，最长 32 个字符；用于地址和引用（`DOCS/getting-started`） |
| `name`、`description` | 描述使用 Markdown |
| `type` | `project`、`team`、`personal` 或 `global`——供你的 `WikiAccess` 参考 |
| `owner_id` | 创建者，以字符串保存 |
| `home_page_id` | 打开空间时显示的页面；默认为第一个根页面 |
| `archived_at` | 标记；已归档的空间仍可阅读 |
| `review_required`、`review_rule`、`freshness_days` | [审核与时效](review.md) |

用户 id 以字符串保存，因此宿主应用可以用整数或 UUID 作为用户主键；本扩展包从不与用户表做 join。

## 页面与页面树

页面属于一个空间，并可选地属于一个父页面；同级页面按 `position` 排序。
`slug` 在创建时根据标题生成（转写为拉丁字母，在空间内唯一，回收站中的页面也计算在内），
之后修改标题时不会改变。

`PageTree` 的操作：

| 方法 | |
|---|---|
| `createPage($space, $title, $body, $kind, $parent, $user, $message, $slug)` | 同时创建第一个版本 |
| `move($page, $parent, $space, $position, $user)` | 拒绝移动到自身的子树中；移动到其他空间时会带上整个子树，并重命名冲突的 slug |
| `copy($page, $parent, $space, $withDescendants, $user, $title)` | 每个副本从版本 1 开始，使用源页面当前的正文和标签 |
| `trash($page, $user)` | 将页面及其未删除的子树作为一批软删除 |
| `restore($page, $user)` | 恢复这一批；若父页面已不存在，该批次的根页面放到空间根下 |
| `archive($page)`、`archiveSpace($space)`、`setHomePage($space, $page)` | 标记 |
| `tree($space)`、`ancestors($page)`、`descendantIds($page)` | 读取 |

子树通过 `parent_id IN (...)` 查询逐层遍历——不使用递归 CTE，因此 SQL 在 SQLite、MySQL 和
PostgreSQL 上都能运行。

## 页面类型

- **`markdown`**——Markdown 文本，在展开[宏](macros.md)之后由面板内置的渲染器渲染
  （带锚点的标题、表格、提示框、` ```mermaid `、` ```openapi `、` ```flow ` 代码块）。
- **`openapi`**——YAML 或 JSON 格式的 OpenAPI 或 Swagger 文档，显示为一个
  ` ```openapi ` 代码块，面板将其绘制为 API 组件。保存时，正文必须能被解析，并且顶层有
  `openapi` 或 `swagger` 键。JSON 会被完整解析；如果应用安装了 `symfony/yaml`，YAML
  也会被完整解析，否则只做结构检查（不允许制表符缩进，顶层须有带版本号的
  `openapi:`/`swagger:` 键）。

## 版本

每次发布都会追加一条 `PageVersion`：`number`（1、2、……）、`title`、`body`、
`author_id`、`message`、`hash`（正文的 SHA-256）、`created_at`。版本记录从不被更新。
页面指向其当前版本（`current_version_id`），并同步其标题。

```php
$editor = app(PageEditor::class);
$result = $editor->publish($page, $body, $title, $baseVersionId, $user, $message);
$result->version;   // the current version after the call
$result->created;   // false when nothing changed
$result->merged;    // true when a stale edit was merged

$editor->restoreVersion($page, 3, $user);   // a new version with the body of v3
$editor->diff($editor->version($page, 1), $editor->version($page, 4));
```

## 草稿

`saveDraft($page, $user, $body, $title, $baseVersionId)` 为每个用户和页面保存一份草稿，
并记录它所基于的版本；`draft()` 读取草稿，`discardDraft()` 删除草稿，发布时会删除发布者的草稿。
如果用户有草稿，页面界面会以该草稿打开编辑器。

## 并发编辑

一次编辑会携带其起始版本的 id。如果在此期间发布了其他版本，`publish()` 会进行三方合并：
base = 编辑起始时的版本，ours = 提交的文本，theirs = 当前版本。

- 不同位置的修改会被合并；合并结果被发布，`merged` 为 `true`。编辑者没有改动的标题会保留另一次编辑的标题。
- 重叠的修改会抛出 `EditConflict`，其中包含 base、双方内容和合并尝试（`toArray()`），
  包括 git 风格的冲突标记。面板会把带标记的合并结果保存为该用户的草稿（基于当前版本），
  并返回 `409`，`errorKey: edit_conflict`。

传入 `null` 作为 base 会跳过此检查（用于导入、恢复）。

## Diff

`Differ` 是自行实现的 Myers 算法（不依赖第三方库）：

```php
$diff = app(Differ::class)->diff($old, $new);
$diff->added; $diff->removed;
$diff->hunks;               // list<Hunk>: old/new start and count, lines
$diff->toArray();           // the same, for JSON
$diff->unified('v1', 'v2'); // `diff -u` text
```

hunk 中的每一行有 `type`（`context`、`add`、`remove`）、行号和文本；与新增行配对的删除行
还带有词级 `segments`（`equal` / `remove` / `add`），用于行内高亮。超过
`content.diff_max_edits` 后，变更块会整体报告为替换而不再细分，以此限制内存占用。

`ThreeWayMerge`（diff3）使用同一个 diff。

## 标签、收藏、关注、最近浏览

`Engagement`：

- `setLabels($page, [...])`、`addLabel`、`removeLabel`、`labels($page)`、
  `labelled($label, $user)`（可见页面的查询）。标签为小写，单词之间用短横线连接，最长 64 个字符。
- `favourite($page, $user, $on)`、`isFavourite`、`favourites($user)`。
- `watch($pageOrSpace, $user, $on)`、`isWatching`、`watcherIds($page)`——页面及其所在空间的关注者，
  供你发送通知使用。
- `recordView($page, $user)`（页面界面会调用它）、`recentlyViewed($user)`。

个人列表只返回用户仍然可见且不在回收站中的页面。
