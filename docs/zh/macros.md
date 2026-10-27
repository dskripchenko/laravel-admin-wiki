# 宏

Markdown 页面在显示之前，其中的宏会被展开为 Markdown。展开过程是文本和 `RenderContext`
（页面、阅读者、页面查找器、URL 生成器和访问控制契约）的纯函数，因此易于测试，也可以在面板之外运行。

## 语法

- `{{name}}` 或 `{{name:argument}}`——具名宏。单独占一行时是**块级**调用，否则是**行内**调用。
- 模式宏通过正则表达式匹配正文文本，例如 `GAL-12` 这样的任务编号。

宏永远不会在围栏代码块、行内代码、链接（文本和目标）或裸 URL 中展开。未知的 `{{names}}` 保持原样。
执行失败的宏会在原处显示一条警告，而不会破坏整个页面。

## 内置宏

| 宏 | 结果 |
|---|---|
| `{{toc}}`、`{{toc:4}}` | 页面中 2 到 3 级（或指定深度）标题的列表，链接到面板渲染出的锚点 |
| `{{children}}`、`{{children:SPACE/slug}}` | 指向子页面的链接 |
| `{{include:SPACE/slug}}`、`{{include:slug}}` | 另一个页面的当前正文，其中的宏也会展开；OpenAPI 页面以 ` ```openapi ` 代码块的形式嵌入 |

`{{include}}` 会拒绝以下情况：阅读者无权查看的页面（报告为未找到）、通过循环包含自身的页面，
以及嵌套深度超过 `content.include_depth`。

## 注册自定义宏

在服务提供者的 `boot()` 中注册：

```php
use Dskripchenko\LaravelAdminWiki\Macros\MacroCall;
use Dskripchenko\LaravelAdminWiki\Macros\MacroRegistry;
use Dskripchenko\LaravelAdminWiki\Macros\RenderContext;

public function boot(MacroRegistry $macros): void
{
    // {{issues:project = GAL and status = open}}
    $macros->macro('issues', function (MacroCall $call, RenderContext $context): string {
        $issues = Issue::query()->visibleTo($context->user)->search((string) $call->argument)->limit(20)->get();

        return $issues->map(fn ($i) => '- '.$i->key.' '.$i->title)->implode("\n");
    });

    // GAL-12 → a link with the live status
    $macros->patternUsing('/\b([A-Z][A-Z0-9]+-\d+)\b/', function (array $match, RenderContext $context): string {
        $issue = Issue::findByKey($match[1]);

        return $issue === null ? $match[0] : '['.$issue->key.' · '.$issue->status.'](/admin/r/issues/'.$issue->id.')';
    });
}
```

也可以实现 `Macro`（`name()`、`expand(MacroCall, RenderContext)`）或
`PatternMacro`（`pattern()`、`replace(array $match, RenderContext)`），并将其传给
`register()` / `pattern()`。`forget($name)` 可移除一个宏，包括内置宏。

`MacroCall` 包含 `name`、`argument`（或 `null`）、`block`、`raw`（调用的原始写法）、
`document`（完整文本，`{{toc}}` 需要它）和 `expander`（用于展开嵌套的 Markdown，`{{include}}`
就是这样做的）。`RenderContext` 提供 `page`、`user`、`pages`（一个 `PageLookup`）、`urls`、
`access`、`resolve('SPACE/slug')`、`canView($page)`、`urlOf($page)` 和 `nested($page)`。

注册表是一个由所有请求和租户共享的单例：请保持宏无状态，并从上下文中读取每个请求的数据。
宏以你的应用的信任级别运行——读取数据时请检查访问权限，并确保它写出的内容不包含原始 HTML
（无论如何，面板都会把 HTML 当作文本显示）。

## 渲染

```php
$markdown = app(PageRenderer::class)->render($page, $user);            // the current body
$markdown = app(PageRenderer::class)->render($page, $user, $draftBody); // any body
```

结果是供面板渲染器（`Layout::markdown()`）使用的 Markdown。该渲染器不支持反斜杠转义，
因此本扩展包写入 Markdown 的数据（链接中的标题）会改用其他方式处理：链接文本中的方括号会被替换为全角形式。
