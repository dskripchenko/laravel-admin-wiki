# 页面限制

与 Confluence 一样，在你的 [`WikiAccess`](access.md) 对其所在空间的授权之上，
页面还可以指定**谁可以查看它**以及**谁可以编辑它**。

| | 作用范围 | 是否继承 |
|---|---|---|
| **view** | 该页面及其所有后代 | 是——若有多个受限的祖先页面，用户必须逐一满足 |
| **edit** | 仅该页面本身 | 否 |

限制是一个**主体**列表：`user:<id>` 和 `group:<name>`。没有某类列表的页面，在该类上不受限制。
限制只会**收紧**权限：列表中的用户仍需 `WikiAccess` 允许访问该空间；而不在列表中的任何人——
包括空间管理员——都无法通过。

## 组

本扩展包并不了解你的用户组。绑定一个 `GroupResolver`，让 `group:<name>` 主体具有实际意义：

```php
use Dskripchenko\LaravelAdminWiki\Contracts\GroupResolver;

final class TeamGroups implements GroupResolver
{
    public function groupsOf(Authenticatable $user): array
    {
        return $user->teams()->pluck('slug')->all();   // ['backend', 'security']
    }
}

$this->app->scoped(GroupResolver::class, TeamGroups::class);
```

默认实现（`NoGroups`）不识别任何组：此时限制只能指定用户。

## 在代码中使用

```php
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;

$restrictions = app(PageRestrictions::class);

$restrictions->set($page, RestrictionType::View, ['group:security', 'user:42'], actor: $user);
$restrictions->set($page, RestrictionType::Edit, ['user:42'], actor: $user);
$restrictions->set($page, RestrictionType::View, []);          // lift

$restrictions->subjects($page, RestrictionType::View);          // ['user:7', 'group:security', 'user:42']
$restrictions->canView($user, $page);
$restrictions->canEdit($user, $page);
$restrictions->hiddenPageIds($user);                           // what Page::visibleTo() leaves out
$restrictions->viewRestrictions($page);                        // [['page_id' => …, 'subjects' => […]], …] nearest first
$restrictions->restricted($space);                             // the restricted pages of a space, for its administrators
```

- 单独的 id（`42`）表示 `user:42`；`user:`/`group:` 以外的内容会被丢弃。
- **不会把自己锁在外面：**如果执行操作的用户不在其设置的列表中，会自动把他加入列表。
  空间管理员可以列出空间中的受限页面并解除限制，而无需能看到这些页面。

## 适用位置

通过 `Access\PageAccess` 和 `Page::visibleTo()`，在本扩展包读取页面的所有地方生效：

| 位置 | |
|---|---|
| `Page::query()->visibleTo($user)` | 追加 `id NOT IN (<hidden pages>)`；收藏、最近浏览、标签以及各界面的页面查找都经过它 |
| 页面和 diff 界面 | 隐藏的页面视为“未找到” |
| 空间的页面树、页面数量和回收站，移动/复制的目标 | `PageTree::visibleTree($space, $user)` 会排除隐藏的页面（及其子树） |
| 子页面列表、`{{children}}`、`{{include}}` | 隐藏的页面被排除 / 视为“未找到” |
| 编辑、修改建议、评论 | `canEdit` 会叠加编辑限制；提出建议和评论需要查看权限 |

隐藏页面集合在每个请求中对每个用户只计算一次：读取所有查看限制（数量通常很少），
并逐层遍历它们的子树（可移植的 SQL，不使用递归 CTE）。移动和恢复操作会刷新该集合。

## 搜索索引

限制会改变谁能找到某个页面。请监听 `PageRestrictionsChanged`（`page`、`type`、`subjects`、
`pageIds`——该页面，对于查看限制还包括其所有后代——`userId`；在提交后触发）并重新索引这些页面；
将 `viewRestrictions($page)` 与文档一起存储并在查询时据此过滤（用户必须匹配每个列表中的至少一个主体），
或者干脆不把受限页面放入索引。移动也会改变继承的限制：`PageMoved` 已经列出了被移动的子树。

## 面板

- 页面界面上的 **More → Restrictions**（`setRestrictions`；`view_subjects`、`edit_subjects`）：
  面向该页面的编辑者。
- 页面上方的提示说明谁可以查看它（自身的和继承的限制）以及谁可以编辑它。
- 空间界面上的 **Page restrictions** 选项卡和 **Lift a page's restrictions**
  （`liftRestrictions`、`restricted_page`）：面向空间管理员（`admin.wiki.manage` 和 `canAdminister`）。
