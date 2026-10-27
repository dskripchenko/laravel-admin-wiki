# 审核与时效

可选功能，按空间设置，且与具体引擎无关：由普通的服务、状态和事件组成，宿主应用日后可以用自己的流程引擎来驱动它们。

## 页面状态

`pages.status`（`PageStatus`）是页面流程的投影：

| 状态 | 含义 |
|---|---|
| `draft` | 尚未被批准的版本：审核空间中的新页面，或已发布页面的一次等待送审的编辑（“需要修改”或撤回之后也是此状态） |
| `in_review` | 该版本正在等待审核人 |
| `published` | 当前版本已获批准——或者该空间不需要审核 |
| `outdated` | 超过空间的时效期限仍无人发布或确认该页面 |

```
draft ──submit──▶ in_review ──approve (rule met)──▶ published ──freshness──▶ outdated
  ▲                  │ changes needed / withdraw         ▲                     │ confirm / new version
  └──────────────────┘                                    └─────────────────────┘
```

## 空间设置

| 列 | |
|---|---|
| `review_required` | 对已发布页面的编辑需要等待批准 |
| `review_rule` | `all`（每位审核人都要批准）或 `any`（一位即可）；作为新审核的默认值 |
| `freshness_days` | 超过此天数没有新版本或确认，已发布的页面会变为 `outdated`；null——永不过期 |

## 审核模式下的编辑

在启用了 `review_required` 的空间中：

- **新页面**的第一个版本即为当前版本（没有其他内容可显示），状态为 `draft`；批准后即发布；
- 对**已发布（或已过期）页面的编辑**会写为**待审核版本**（`pages.pending_version_id`）；
  已发布的版本仍为当前版本，读者依然可见。`PageEditor::publish()` 返回
  `PublishResult::$pending = true`，并派发 `PageVersionDrafted`，而不是 `PageVersionPublished`；
- 后续编辑基于待审核版本进行（并发编辑会与它合并）；新的编辑会取代上一版本尚未完成的审核；
- 被接受的[修改建议](proposals.md)和恢复的版本走同样的流程；
- 批准后，待审核版本成为当前版本：派发 `PageVersionPublished`，评论被迁移，
  `verified_at` 开始计算时效期限。

比当前版本更新的版本从未被发布过：历史记录和 diff 界面只向该页面的编辑者以及未完成审核的审核人显示它们。

## 在代码中使用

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

- 审核人是用户 id。提交者永远不能审核自己的提交；最多 50 人；每人只能投票一次。
- 任何审核人给出 `changes_requested` 都会结束本次审核，并将页面退回到 `draft`。
- `PageEditor::setStatus($page, PageStatus::…)` 可直接设置状态（来自外部的信号、导入）。

## 从外部驱动

每次状态转换都是一个事件，在提交后触发：

| 事件 | |
|---|---|
| `PageStatusChanged` | `page`、`from`、`to`、`userId`——每次状态变化 |
| `PageVersionDrafted` | 一次编辑成为待审核版本 |
| `ReviewRequested` | `review`（含 `votes`）、`userId` |
| `ReviewVoteCast` | `review`、`vote` |
| `ReviewCompleted` | `review`（`approved` 或 `changes_requested`）、`published` |

当 `admin-wiki.review.auto_publish` 设为 `false` 时，满足规则只会完成审核
（`ReviewCompleted`，`published = false`）；宿主应用在其自身流程决定时，通过 `publishApproved()` 发布
（如果已批准的版本已被更新的编辑取代，则会被拒绝）。“无审核”预设就是 `review_required = false`。

## 时效

```bash
php artisan wiki:mark-outdated
```

请每天调度执行一次（如果数据表位于租户 schema 中，则按租户分别执行）。它会把设置了 `freshness_days`
的空间中、`verified_at`（若从未确认过则为 `updated_at`）早于该期限的已发布且未归档的页面标记为 `outdated`。
发布新版本或执行 **Confirm it is current** 会使页面重新变为 `published`。

## 面板

- **Review** 徽标（状态），以及当某个版本等待批准或页面已过期时的提示；
- **Review** 选项卡：从已发布版本到待审核版本的 diff（面向编辑者和审核人）以及投票情况；
- **Send for review**（`submitReview`：`reviewers`、`review_rule`、`review_message`），
  面向审核空间中 `draft` 状态页面的编辑者；
- **Approve** / **Changes needed**（`approveReview`、`requestChanges`：`review_note`），
  面向未完成审核的审核人；
- **More → Withdraw from review**（`withdrawReview`）和 **Confirm it is current**
  （`confirmFresh`），面向编辑者；
- 对编辑者而言，编辑对话框会以待审核版本打开；
- 空间列表中的空间设置：审核、规则、时效期限。
