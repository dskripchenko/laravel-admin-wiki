# 访问控制契约

面板权限（`admin.wiki.*`）说明某个角色从事哪类工作。至于用户可以阅读、编辑和管理哪些空间，
则由你的应用通过 `WikiAccess` 决定：

```php
namespace Dskripchenko\LaravelAdminWiki\Contracts;

interface WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool;

    public function canEdit(?Authenticatable $user, Space|Page $target): bool;

    public function canAdminister(?Authenticatable $user, Space $space): bool;

    /**
     * @param  Builder<Space>  $query
     * @return Builder<Space>
     */
    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder;
}
```

- `canEdit` 涵盖页面的创建、编辑、发布、移动、复制、打标签、归档、移入回收站和恢复。
  当判断可能取决于具体页面时，传入的是页面。
- `canAdminister` 涵盖空间本身：名称、描述、归档。
- `scopeVisibleSpaces` 必须**在 SQL 中**过滤（where 条件、join、子查询），绝不能在加载后过滤：
  列表依赖它分页，页面则通过 `whereIn('space_id', <your query>->select('id'))` 过滤。
  请保持它与 `canView` 一致。
- 匿名调用者（控制台命令、队列任务）的 `$user` 为 `null`。

适用位置：

| 位置 | 检查 |
|---|---|
| `Space::query()->visibleTo($user)`、`Page::query()->visibleTo($user)` | `scopeVisibleSpaces` |
| 空间列表（resource） | 搜索、读取、更新、删除只能看到可见空间；更新需要 `canAdminister` |
| 空间、页面和 diff 界面 | 不可见的页面或空间视为“未找到” |
| 每个修改数据的界面方法 | `admin.wiki.edit`（或 `.manage`）**以及** `canEdit` / `canAdminister` |
| `{{include}}`、`{{children:…}}` | 对阅读者检查被引用页面所在空间的 `canView` |
| 收藏、最近浏览 | 仅可见页面 |
| 每次页面查找、页面树、子页面列表、宏 | 还要检查页面的[限制](restrictions.md) |

## 修改建议与评论

提出修改建议（[修改建议](proposals.md)）和发表评论（[行内评论](comments.md)）需要用户已登录且有权查看该页面。
默认情况下仅此而已。若要进一步收紧，可在实现 `WikiAccess` 的同一个类上实现可选的
`ContributionAccess`：

```php
namespace Dskripchenko\LaravelAdminWiki\Contracts;

interface ContributionAccess
{
    public function canPropose(?Authenticatable $user, Page $page): bool;

    public function canComment(?Authenticatable $user, Page $page): bool;
}
```

本扩展包仍会先检查查看权限，因此这些方法只能收紧权限。`PermissiveAccess` 的实现是“所有已登录用户”。

## 页面的访问路径

本扩展包通过一个类 `Access\PageAccess` 判断页面权限：先是针对空间的 `WikiAccess`，
然后是它自身更严格的规则——页面的[限制](restrictions.md)和 `ContributionAccess`。
在你自己的代码中展示 wiki 页面时也请使用它：

```php
app(PageAccess::class)->canView($user, $page);
app(PageAccess::class)->canEdit($user, $page);
app(PageAccess::class)->canPropose($user, $page);
app(PageAccess::class)->canComment($user, $page);
```

## 绑定你的实现

```php
// config/admin-wiki.php
'access' => App\Wiki\ProjectAccess::class,
```

或者在服务提供者中绑定（`scoped` 使其在 Octane 下按请求隔离）：

```php
$this->app->scoped(WikiAccess::class, App\Wiki\ProjectAccess::class);
```

请保证该实现在请求之间无状态。

## 默认实现

`PermissiveAccess` 允许所有人阅读所有空间，并允许所有已登录用户编辑和管理所有空间。
它适用于单个团队或独立部署；面板权限依然生效。

## 示例

个人空间仅其所有者可见，全局空间只读，项目空间按成员身份开放：

```php
final class ProjectAccess implements WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool
    {
        return $this->scopeVisibleSpaces(Space::query()->whereKey($space->id), $user)->exists();
    }

    public function canEdit(?Authenticatable $user, Space|Page $target): bool
    {
        $space = $target instanceof Page ? $target->space : $target;

        return $user !== null && $space->type !== SpaceType::Global && $this->canView($user, $space);
    }

    public function canAdminister(?Authenticatable $user, Space $space): bool
    {
        return $user !== null && $space->owner_id === (string) $user->getAuthIdentifier();
    }

    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder
    {
        $id = $user === null ? null : (string) $user->getAuthIdentifier();

        return $query->where(fn (Builder $q) => $q
            ->whereIn('type', ['global', 'team'])
            ->orWhere(fn (Builder $q) => $q->where('type', 'personal')->where('owner_id', $id))
            ->orWhere(fn (Builder $q) => $q->where('type', 'project')
                ->whereIn('key', ProjectMember::query()->where('user_id', $id)->select('project_key'))));
    }
}
```
