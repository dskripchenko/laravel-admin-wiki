<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Sync;

use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageLabel;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Services\PageTree;
use Dskripchenko\LaravelAdminWiki\Services\TreeNode;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Writes a space, or a subtree, as a directory of files — the export half
 * of a git synchronisation, with no VCS of its own:
 *
 *     getting-started.md             a page without children
 *     guides/index.md                a page with children…
 *     guides/deploy.md               …and its children beside it
 *     api.yaml                       an OpenAPI page
 *
 * Every file starts with YAML front matter: title, slug, labels, the
 * position among siblings and the version it was exported from (an import
 * uses it as the base of a three-way merge). The body follows unchanged.
 */
class SpaceExport
{
    public function __construct(private readonly PageTree $tree) {}

    /**
     * The files of the export, relative path → content, in tree order.
     *
     * @param  Page|null  $root  export only this page and its descendants
     * @param  Authenticatable|null  $viewer  leave out pages this user's view restrictions hide
     * @return array<string, string>
     */
    public function files(Space $space, ?Page $root = null, ?Authenticatable $viewer = null): array
    {
        $nodes = $viewer === null ? $this->tree->tree($space) : $this->tree->visibleTree($space, $viewer);
        if ($root !== null) {
            $nodes = array_values(array_filter(iterator_to_array(TreeNode::flatten($nodes), false), static fn (TreeNode $n): bool => $n->page->id === $root->id));
            if ($nodes === []) {
                throw new WikiException('Страница не найдена');
            }
        }

        $pages = iterator_to_array(TreeNode::flatten($nodes), false);
        $ids = array_map(static fn (TreeNode $n): int => $n->page->id, $pages);
        $labels = [];
        foreach (PageLabel::query()->whereIn('page_id', $ids)->orderBy('label')->get(['page_id', 'label']) as $row) {
            $labels[$row->page_id][] = $row->label;
        }
        $versions = [];
        foreach (PageVersion::query()->whereIn('id', Page::query()->whereIn('id', $ids)->select('current_version_id'))->get(['id', 'page_id', 'number', 'body']) as $version) {
            $versions[$version->page_id] = $version;
        }

        $files = [];
        $this->walk($nodes, '', $labels, $versions, $files);

        return $files;
    }

    /**
     * Writes the export into a directory (created when missing) and returns
     * the relative paths written. Files of pages that no longer exist are
     * not removed: export into an empty directory, or let the VCS tell the
     * removed paths.
     *
     * @return list<string>
     */
    public function export(Space $space, string $directory, ?Page $root = null, ?Authenticatable $viewer = null): array
    {
        $directory = rtrim($directory, '/\\');
        $written = [];
        foreach ($this->files($space, $root, $viewer) as $path => $content) {
            $target = $directory.'/'.$path;
            $dir = dirname($target);
            if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new WikiException('Не удалось создать каталог :dir', ['dir' => $dir]);
            }
            if (file_put_contents($target, $content) === false) {
                throw new WikiException('Не удалось записать файл :path', ['path' => $path]);
            }
            $written[] = $path;
        }

        return $written;
    }

    /**
     * The file extension of a page: `.md`, or `.yaml` for OpenAPI (a JSON
     * document is valid YAML).
     */
    public static function extension(PageKind $kind): string
    {
        return $kind === PageKind::OpenApi ? 'yaml' : 'md';
    }

    /**
     * @param  list<TreeNode>  $nodes
     * @param  array<int, list<string>>  $labels
     * @param  array<int, PageVersion>  $versions  by page id
     * @param  array<string, string>  $files
     */
    private function walk(array $nodes, string $prefix, array $labels, array $versions, array &$files): void
    {
        foreach ($nodes as $position => $node) {
            $page = $node->page;
            if (preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/u', $page->slug) !== 1) {
                throw new WikiException('Адрес страницы :slug нельзя сделать именем файла', ['slug' => $page->slug]);
            }
            $extension = self::extension($page->kind);
            $path = $node->children === []
                ? $prefix.$page->slug.'.'.$extension
                : $prefix.$page->slug.'/index.'.$extension;
            $version = $versions[$page->id] ?? null;
            $meta = ['title' => $page->title, 'slug' => $page->slug];
            if (($labels[$page->id] ?? []) !== []) {
                $meta['labels'] = Cast::strings($labels[$page->id]);
            }
            $meta['position'] = $position;
            if ($version !== null) {
                $meta['version'] = $version->number;
            }
            $files[$path] = FrontMatter::compose($meta, $version->body ?? '');
            $this->walk($node->children, $prefix.$page->slug.'/', $labels, $versions, $files);
        }
    }
}
