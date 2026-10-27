# 修改建议

一种用于处理不直接发布的编辑的统一机制：

- 没有编辑权限的阅读者在面板中提出修改建议；
- 语言模型建议更新某个页面；
- git 导入带来了一个已修改的文件（见[导出与导入](git.md)）。

一条修改建议包含页面的**完整新正文**（和标题）、它所基于的版本、来源、理由以及支持它的链接。
编辑者以 diff 的形式查看它，并决定接受或拒绝。接受后会**以接受者的身份**发布一个新版本，
版本说明中注明该修改建议及其来源。

## 模型

`ChangeProposal`（`wiki_change_proposals`）：

| 字段 | |
|---|---|
| `page_id`、`base_version_id` | 页面以及正文所基于的版本 |
| `title`、`body` | 建议的状态 |
| `source` | `user`、`llm` 或 `git`（`ProposalSource`） |
| `rationale`、`links` | 原因与出处（URL 或引用的列表，最多 20 个） |
| `reference` | 用于自动生成的建议：文件路径和提交、运行 id |
| `author_id` | 提议者；自动生成的建议为 `null` |
| `status` | `open`、`accepted`、`rejected`、`superseded`（`ProposalStatus`） |
| `decided_by`、`decided_at`、`decision_note` | 由谁决定、何时决定、为何如此决定 |
| `version_id` | 接受时写入的版本 |
| `superseded_by` | 取代本建议的那条建议 |

## 在代码中使用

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

- 既不改变正文也不改变标题的建议会被拒绝；正文会像发布时一样进行校验（大小、UTF-8、OpenAPI）。
- **取代。**新建议会取代同一页面、同一来源、同一作者的未决建议：修正后的建议或重复的导入不会堆积。
  被取代的建议状态变为 `superseded`，并记录 `superseded_by`。
- **接受**通过 `PageEditor::publish()` 以建议的基础版本进行发布。如果页面在此期间已有更新，
  修改会与当前版本进行三方合并；合并无冲突则发布，有冲突则抛出 `ProposalConflict`
  （一个携带 `EditConflict` 的 `WikiException`），建议**保持未决状态**。接受者自己对该页面的草稿不受影响。
  版本说明为 `Accepted proposal #12 (source: llm): <first line of the rationale>`。
  对于处于[审核](review.md)中的页面，该版本与其他编辑一样需要等待批准。
- 接受和拒绝会锁定建议所在的行：两名编辑者同时决定时不会都发布它；后者会收到“已处理”的提示。

该服务本身不检查访问权限，由调用方决定（面板会进行检查，见下文）。

## 谁可以提出建议

需要能查看该页面（空间及[限制](restrictions.md)）并且已登录。默认情况下这就足够了。
如需自行决定，请在你的 `WikiAccess` 类上实现可选的 `ContributionAccess`——
见[访问控制](access.md#修改建议与评论)。

处理建议需要 `admin.wiki.edit` 权限以及该页面的 `canEdit`。

## 面板

- **Suggest an edit**（命令栏，方法 `proposeChange`）——显示给能够查看并提出建议、但不能编辑的用户。
  包含标题、正文（与编辑时相同的编辑器）、“为什么需要修改”以及链接。基础版本是阅读者看到的版本
  （状态中的 `current_version_id`）。
- **Proposals (N)** 选项卡——每条未决建议一个区块：来源、作者、日期、理由、链接、
  是否适用于当前版本、能否干净合并或存在冲突，以及统一格式的 diff。
- **More → Accept a proposal / Reject a proposal**（`acceptProposal`、
  `rejectProposal`；`proposal_id`、`decision_note`）——面向编辑者。存在冲突的建议会返回 422 并附带原因。

状态：`proposals`——`id`、`source`、`title`、`author`、`created_at`、
`rationale`、`links`、`reference`、`base_version`、`applies`
（`current|merges|conflicts`）、`added`、`removed`、`unified`。

## 事件

`ChangeProposalSubmitted`（`proposal`、`supersededIds`）、
`ChangeProposalAccepted`（`proposal`、`version`、`userId`）、
`ChangeProposalRejected`（`proposal`、`userId`）——均在提交后触发。
