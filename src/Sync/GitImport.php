<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Sync;

use Dskripchenko\LaravelAdminWiki\Enums\ProposalSource;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Services\ChangeProposals;
use Dskripchenko\LaravelAdminWiki\Services\PageEditor;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Reads a directory in the layout SpaceExport writes and turns every file
 * that differs from its page into a change proposal with the source `git`
 * — the import half of a git synchronisation; checking out the commit is
 * the caller's job.
 *
 * A file finds its page by the `slug` of its front matter, or by its name
 * (`deploy.md`, `guides/index.md` → `guides`). The `version` it was
 * exported from becomes the proposal's base, so accepting it merges with
 * whatever was edited in the panel since. Files whose page does not exist
 * are reported, not created: a proposal changes an existing page.
 */
class GitImport
{
    private const EXTENSIONS = ['md', 'markdown', 'yaml', 'yml'];

    public function __construct(private readonly ChangeProposals $proposals) {}

    /**
     * @param  string|null  $reference  the commit (or branch) the files come from; kept on each proposal
     */
    public function import(Space $space, string $directory, ?string $reference = null, ?Authenticatable $author = null): ImportResult
    {
        return $this->importFiles($space, $this->read($directory), $reference, $author);
    }

    /**
     * @param  array<string, string>  $files  relative path → content
     */
    public function importFiles(Space $space, array $files, ?string $reference = null, ?Authenticatable $author = null): ImportResult
    {
        ksort($files);
        $proposed = [];
        $unchanged = [];
        $unmatched = [];
        $failed = [];
        foreach ($files as $path => $content) {
            [$meta, $body] = FrontMatter::split($content);
            $slug = is_string($meta['slug'] ?? null) && $meta['slug'] !== '' ? $meta['slug'] : self::slugOf($path);
            $page = Page::query()->where('space_id', $space->id)->where('slug', $slug)->first();
            if ($page === null) {
                $unmatched[] = $path;

                continue;
            }
            $page->setRelation('space', $space);

            try {
                $title = PageEditor::title(is_string($meta['title'] ?? null) && $meta['title'] !== '' ? $meta['title'] : $page->title);
                $base = $this->base($page, $meta['version'] ?? null);
                if ($base !== null && $base->body === $body && $base->title === $title) {
                    $unchanged[] = $path;

                    continue;
                }
                $proposed[$path] = $this->proposals->propose(
                    $page,
                    $body,
                    ProposalSource::Git,
                    $author,
                    (string) __('Импорт из git: :path', ['path' => $path]),
                    [],
                    $base?->id,
                    $title,
                    $reference === null || $reference === '' ? $path : $path.'@'.$reference,
                );
            } catch (WikiException $e) {
                $failed[$path] = $e->translated();
            }
        }

        return new ImportResult($proposed, $unchanged, $unmatched, $failed);
    }

    /**
     * The page files under a directory, relative path → content. Symbolic
     * links are not followed.
     *
     * @return array<string, string>
     */
    public function read(string $directory): array
    {
        $root = realpath($directory);
        if ($root === false || ! is_dir($root)) {
            throw new WikiException('Каталог :dir не найден', ['dir' => $directory]);
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file instanceof \SplFileInfo || $file->isLink() || ! $file->isFile()
                || ! in_array(strtolower($file->getExtension()), self::EXTENSIONS, true)) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (str_starts_with($relative, '.') || str_contains($relative, '/.')) {
                continue;
            }
            $content = file_get_contents($file->getPathname());
            if ($content !== false) {
                $files[$relative] = $content;
            }
        }

        return $files;
    }

    /**
     * `guides/deploy.md` → `deploy`; `guides/index.md` → `guides`.
     */
    public static function slugOf(string $path): string
    {
        $name = pathinfo($path, PATHINFO_FILENAME);
        if ($name === 'index') {
            $dir = dirname($path);

            return $dir === '.' ? '' : basename($dir);
        }

        return $name;
    }

    /**
     * The version the file was exported from, or the current one.
     */
    private function base(Page $page, mixed $number): ?PageVersion
    {
        $number = Cast::nullableInt($number);
        if ($number !== null) {
            $version = PageVersion::query()->where('page_id', $page->id)->where('number', $number)->first();
            if ($version !== null) {
                return $version;
            }
        }

        return $page->current_version_id === null ? null : PageVersion::query()->find($page->current_version_id);
    }
}
