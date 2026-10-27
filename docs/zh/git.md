# 导出与导入（git 原语）

这是构建 git 同步所需的两个服务，不依赖任何版本控制系统：检出、提交和创建合并请求由调用方负责
（Galley 使用其自己的 VCS 扩展包来完成）。

## 目录结构

```
getting-started.md          a page without children
guides/index.md             a page with children…
guides/deploy.md            …and its children inside its directory
guides/api.yaml             an OpenAPI page (a JSON body is valid YAML)
```

每个文件都以 YAML front matter 开头，之后是逐字节原样保存的页面正文：

```markdown
---
title: "Deploy"
slug: "deploy"
labels: ["ops", "runbook"]
position: 0
version: 7
---
# Deploy
…
```

`position` 是在同级页面中的顺序；`version` 是导出该文件时所依据的版本。OpenAPI 文件在规范之前
带有同样的 front matter 块（在把文件交给 OpenAPI 工具之前请先去掉它，或者只在 wiki 中使用这些文件）。

front matter 是一个很小的 YAML 子集（`Sync\FrontMatter`）：带引号和不带引号的标量、
流式（`[a, b]`）和块式（`- a`）列表、注释。无需任何 YAML 库。

## 导出

```php
use Dskripchenko\LaravelAdminWiki\Sync\SpaceExport;

$export = app(SpaceExport::class);

$files = $export->files($space);                                // ['guides/index.md' => '---…', …]
$paths = $export->export($space, '/tmp/checkout/docs');          // writes, returns the paths
$paths = $export->export($space, $dir, root: $guidesPage);       // a subtree
$paths = $export->export($space, $dir, viewer: $serviceAccount); // without pages its restrictions hide
```

回收站中的页面不会被导出。已不存在的页面所对应的文件不会被删除：请导出到一个干净的目录，
或者让版本控制系统报告被删除的文件。

## 导入

```php
use Dskripchenko\LaravelAdminWiki\Sync\GitImport;

$result = app(GitImport::class)->import($space, '/tmp/checkout/docs', reference: $commitSha);

$result->proposed;   // ['guides/deploy.md' => ChangeProposal, …]
$result->unchanged;  // files equal to their page (or to the version they were exported from)
$result->unmatched;  // files whose slug has no page in the space
$result->failed;     // ['guides/api.yaml' => 'reason', …]
```

- 文件通过 front matter 中的 `slug` 找到对应页面，否则根据文件名匹配
  （`deploy.md` → `deploy`，`guides/index.md` → `guides`）。
- 修改过的文件会成为一条[修改建议](proposals.md)，来源为 `git`，引用为 `path@commit`，
  标题取自 front matter 中的 `title`。其基础版本是导出时的 `version`，因此接受它时会与此后在面板中所做的修改进行三方合并；
  存在冲突时会在接受时被拒绝。
- 重复导入会取代该页面之前未决的 git 建议。
- 文件中的标签和位置不会被导入；新文件不会创建页面（它们被报告为 `unmatched`）。
- 隐藏的文件和目录（`.git/…`）以及符号链接会被跳过；
  `importFiles($space, [$path => $content])` 可以直接接收文件内容。
