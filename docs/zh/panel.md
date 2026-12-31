# 面板界面

所有界面都需要 `admin.wiki.view`。会修改数据的操作还需要 `admin.wiki.edit`
（空间需要 `admin.wiki.manage`），并且在方法内部还会根据你的 [`WikiAccess`](access.md) 进行检查，
因此隐藏按钮从来都不是唯一的保护措施。

界面之间的链接由 `PageUrlGenerator` 生成（默认为 `PanelUrls`，位于 `config('admin.path')` 之下）；
绑定你自己的实现即可让链接指向其他位置。

## Wiki——`/screens/wiki`

位于侧边栏。选项卡：可见空间、你的收藏、最近浏览的页面。状态：`spaces`、`favourites`、`recent`。

## 空间——resource `wiki-spaces`

可见空间的列表，包含键、名称、类型和归档日期；键链接到空间界面。支持创建（键会被校验并转为大写，
创建者成为所有者），编辑名称、类型、描述以及[审核](review.md)设置：是否需要审核、规则、时效期限。

## 页面模板——resource `wiki-templates`

全局模板以及可见空间的模板；见[模板](templates.md)。

## 空间——`/screens/wiki-space?space=KEY`

键、类型、所有者、页面数量、状态、描述，然后是选项卡：

- **Pages**——以嵌套链接列表形式显示的页面树（主页和已归档页面会被标注）；
- **Trash**——被移入回收站的内容，每批一行。

操作：**New page**（标题、类型、父页面）、**From a template**
（[模板](templates.md)，`createFromTemplate`）、**Restore from trash**、
**Watch**、**Archive** 以及 **Lift a page's restrictions**
（`liftRestrictions`；两者都需要 `manage` + `canAdminister`）。管理员还会看到一个
**Page restrictions** 选项卡，列出受限页面。

因[限制](restrictions.md)而对用户隐藏的页面，不会出现在页面树、页面数量和回收站中。

状态：`space_id`、`key`、`name`、`type`、`owner`、`status`、`pages`、
`watching`、`trash`。

## 页面——`/screens/wiki-page?space=KEY&slug=…`

不带 `slug` 时打开空间的主页。打开页面时会将其记入“最近浏览”。

- 面包屑导航（空间 / 祖先页面 / 页面）；
- 版本、日期、作者、标签、状态、你的草稿、帮助键（仅编辑者可见）；
- 选项卡：**Page**（渲染后的内容，带目录）、**Child pages**、
  **History**（每个版本都链接到其变更）、**Comments**（行内讨论串，孤立的单独列出）、
  **Proposals**（未决的修改建议及其 diff）。

操作：

| 操作 | 方法 | |
|---|---|---|
| Edit | 打开 `wiki-edit` 模态框 | 标题、正文（核心的 `Markdown` 字段；OpenAPI 页面使用带 YAML 的 `Code`）、说明；底部：**Save draft**（`saveDraft`）、**Publish**（`publish`） |
| New child page | `createChild` | |
| From a template | `createFromTemplate` | 基于[模板](templates.md)创建子页面 |
| Add to favourites / Watch | `toggleFavourite`、`toggleWatch` | |
| Suggest an edit | `proposeChange` | 面向不能编辑的阅读者；见[修改建议](proposals.md) |
| Comment | `addComment` | `comment_quote`（留空：整个页面）、`comment_body`；见[评论](comments.md) |
| Send for review | `submitReview` | `reviewers`、`review_rule`、`review_message`；见[审核](review.md) |
| Approve / Changes needed | `approveReview`、`requestChanges` | 审核人；`review_note` |
| More → Withdraw from review / Confirm it is current | `withdrawReview`、`confirmFresh` | 编辑者 |
| More → Restrictions | `setRestrictions` | `view_subjects`、`edit_subjects`；见[限制](restrictions.md) |
| More → Reply / Resolve / Reopen a discussion | `replyComment`、`resolveComment`、`reopenComment` | `thread_id`、`reply_body` |
| More → Accept / Reject a proposal | `acceptProposal`、`rejectProposal` | 编辑者；`proposal_id`、`decision_note` |
| More → Compare versions | `compare` | 重定向到 diff 界面 |
| More → Restore a version | `restoreVersion` | |
| More → Move / Copy | `move`、`copy` | 目标：空间根（`space:KEY`）或某个页面（`page:ID`）；移动时可指定在同级中的位置，复制时可指定标题以及“包含子页面” |
| More → Labels | `setLabels` | |
| More → Help for a screen | `setHelpKey` | 编辑者；`help_key`；见[搜索与屏幕帮助](help.md) |
| More → Archive | `toggleArchive` | |
| More → Discard draft | `discardDraft` | |
| More → Move to trash | `trash` | 页面连同其子树；重定向到空间 |

`publish` 接收 `page_id`、`body`、`edit_title`、`message` 和 `base_version_id`
（界面状态中携带这些值）。过期但可合并的编辑会以 `extra.merged = true` 发布；存在冲突的编辑返回 `409`：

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

此时用户的草稿中保存着带标记的合并结果，并基于当前版本：重新打开编辑器即可看到。

状态：`page_id`、`space`、`slug`、`title`、`kind`、`version`、`updated_at`、
`author`、`status`、`labels`、`help_key`、`favourite`、`watching`、`has_draft`、
`draft_saved_at`、`edit_title`、`body`、`base_version_id`、`message`、
`children`、`versions`、`current_version_id`、`proposals`、`comments`、
`restrictions`（`view`、`edit`、`inherited`）、`page_status`、`review_required`、
`pending_version`、`review`（`id`、`status`、`rule`、`votes`）。处于审核中时，
编辑者的编辑对话框（`body`、`edit_title`、`base_version_id`）从待审核版本开始。

## Diff——`/screens/wiki-diff?space=KEY&slug=…&from=N&to=M`

摘要、两个版本的标题，以及放在代码块中的统一格式 diff。状态中携带结构化结果，以便实现更丰富的视图：
`added`、`removed`、`hunks`（带词级 `segments` 的行）、`unified`。

## 吉祥物菜单中的入口

若安装了 `dskripchenko/laravel-admin-mascot`，本包会在点击吉祥物后打开的菜单中加入
“Wiki”。只有拥有 `admin.wiki.view` 的人能看到该项，它指向
`/{admin.path}/screens/wiki`，因此会跟随你为面板设置的路径（包括挂在根路径的面板）。
吉祥物在 `composer.json` 中只是建议（`suggest`），不是依赖：没有它时什么都不会改变。
在 `config/admin-wiki.php` 中设置 `'mascot_menu' => false` 可不添加该项。

## 面板集成的已知限制

- **面板中尚无 diff 组件**——diff 以统一格式文本显示；结构化的 hunk 已放在状态中备用。
- **页面树是一个链接列表。**核心的树视图用于展示按标签排序的整个层级资源；它无法通过页面地址限定在某个空间内，
  也无法按位置排序，且不支持拖放。调整顺序需使用 **Move** 并指定位置。
- **没有定时自动保存。**界面没有客户端定时器；草稿通过 **Save draft** 保存
  （或由你自己的客户端调用 `saveDraft`）。
- **评论以文本形式接收引文。**在渲染后的页面中选择段落以及高亮已锚定的段落，需要在渲染器和
  wysiwyg 编辑器中实现范围装饰。
- **没有在线状态 / 软锁。**并发编辑在发布时通过合并来处理。
