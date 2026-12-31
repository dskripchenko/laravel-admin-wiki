# 快速开始

## 安装

```bash
composer require dskripchenko/laravel-admin-wiki
php artisan migrate
```

`AdminWikiServiceProvider` 由 Laravel 自动发现。它会合并配置、加载迁移和英文翻译、
绑定各项服务，并在 `config('admin.plugins')` 中注册 `AdminWikiPlugin`。

如需修改配置，先发布它：

```bash
php artisan vendor:publish --tag=admin-wiki-config
```

如果你的应用按租户执行迁移，或自行管理迁移文件，请发布迁移并关闭自动加载：

```bash
php artisan vendor:publish --tag=admin-wiki-migrations
```

```php
// config/admin-wiki.php
'run_migrations' => false,
```

## 配置

| 键 | 默认值 | 含义 |
|---|---|---|
| `run_migrations` | `true` | 加载本扩展包的迁移 |
| `access` | `PermissiveAccess::class` | `WikiAccess` 的实现（见[访问控制](access.md)） |
| `users.model` | `null` | 用于显示作者名称的模型；`null` 表示使用面板的用户模型 |
| `users.name_attributes` | `['name', 'email']` | 依次尝试作为显示名称的属性 |
| `content.max_body` | `1048576` | 页面正文的最大大小（字节） |
| `content.include_depth` | `3` | `{{include}}` 允许的最大嵌套深度 |
| `content.diff_context` | `3` | diff 中变更前后保留的未变更行数 |
| `content.diff_max_edits` | `2000` | 编辑数超过此值时，变更块整体显示为替换 |
| `panel.recent_limit` | `20` | “最近浏览”和收藏夹中的条目数 |
| `panel.versions_limit` | `50` | 页面上列出的版本数 |
| `search` | `true` | 面板 ⌘K 面板中的“Wiki”分组，见[搜索与屏幕帮助](help.md) |
| `mascot_menu` | `true` | 若安装了[吉祥物](https://github.com/dskripchenko/laravel-admin-mascot)，在其菜单中加入“Wiki” |

## 第一步

1. 为某个角色授予 `admin.wiki.view`、`admin.wiki.edit` 和
   `admin.wiki.spaces.*` 权限。
2. 打开 **Wiki → Spaces**，创建一个键为 `DOCS` 之类的空间。
3. 打开该空间（列表中的键即为链接），创建第一个页面——第一个根页面会成为该空间的主页。
4. 编辑页面：**Edit** 打开编辑器，**Save draft** 保存你的工作，**Publish** 写入新版本。

## 多租户与长时间运行的 worker

本扩展包使用默认数据库连接和普通的 Eloquent，不保存会话状态，也没有静态缓存。
服务以 `scoped` 方式绑定，因此 Octane worker 和队列任务在每个请求或任务中都会获得新的实例。
只有宏注册表是单例——它保存的是代码而非数据；请在启动时注册宏，而不是在每个请求中注册。

事件实现了 `ShouldDispatchAfterCommit`：在覆盖整个请求的事务中（例如按 schema 划分租户的部署），
监听器只会在事务提交后运行。
