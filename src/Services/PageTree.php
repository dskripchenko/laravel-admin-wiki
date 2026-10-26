<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Content\ContentValidator;
use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Enums\SpaceType;
use Dskripchenko\LaravelAdminWiki\Events\PageDeleted;
use Dskripchenko\LaravelAdminWiki\Events\PageMoved;
use Dskripchenko\LaravelAdminWiki\Events\PageRestored;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageLabel;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spaces and the page tree: create, move, copy, trash and restore.
 *
 * Subtrees are walked level by level with plain `parent_id IN (...)`
 * queries — portable SQL, no recursive CTEs.
 */
class PageTree
{
    public function __construct(
        private readonly PageEditor $editor,
        private readonly ContentValidator $validator,
        private readonly Dispatcher $events,
        private readonly PageRestrictions $restrictions,
    ) {}

    public function createSpace(string $key, string $name, SpaceType $type = SpaceType::Team, ?string $description = null, ?Authenticatable $owner = null): Space
    {
        $key = self::spaceKey($key);
        if (Space::withTrashed()->where('key', $key)->exists()) {
            throw new WikiException('Пространство с ключом :key уже есть', ['key' => $key]);
        }
        $name = trim($name);
        if ($name === '') {
            throw new WikiException('Укажите название пространства');
        }

        return Space::query()->create([
            'key' => $key,
            'name' => mb_substr($name, 0, 255),
            'type' => $type,
            'description' => $description,
            'owner_id' => UserKey::of($owner),
        ]);
    }

    /**
     * A space key: a Latin letter, then letters and digits, upper case.
     */
    public static function spaceKey(string $key): string
    {
        $key = strtoupper(trim($key));
        if (preg_match('/^[A-Z][A-Z0-9]{0,31}$/', $key) !== 1) {
            throw new WikiException('Ключ пространства — латинская буква, затем буквы и цифры, до 32 символов');
        }

        return $key;
    }

    /**
     * Creates a page with its first version. The first root page of a space
     * without a home page becomes the home page.
     */
    public function createPage(
        Space $space,
        string $title,
        string $body = '',
        PageKind $kind = PageKind::Markdown,
        ?Page $parent = null,
        ?Authenticatable $user = null,
        string $message = '',
        ?string $slug = null,
    ): Page {
        $title = PageEditor::title($title);
        $this->validator->validate($kind, $body);
        $this->assertParent($space, $parent);

        return DB::transaction(function () use ($space, $title, $body, $kind, $parent, $user, $message, $slug): Page {
            $page = Page::query()->create([
                'space_id' => $space->id,
                'parent_id' => $parent?->id,
                'position' => $this->nextPosition($space->id, $parent?->id),
                'kind' => $kind,
                'title' => $title,
                'slug' => $this->uniqueSlug($space->id, $slug ?? $title),
                'created_by' => UserKey::of($user),
                'updated_by' => UserKey::of($user),
            ]);
            $page->setRelation('space', $space);
            $this->editor->append($page, $title, $body, $user, $message);

            if ($parent === null && $space->home_page_id === null) {
                $space->forceFill(['home_page_id' => $page->id])->save();
            }

            return $page;
        });
    }

    /**
     * Moves a page with its subtree under a new parent (null: the root of
     * the space), at a position among the new siblings (null: last). Moving
     * into another space carries the subtree along and renames slugs that
     * collide there.
     */
    public function move(Page $page, ?Page $parent, ?Space $space = null, ?int $position = null, ?Authenticatable $user = null): Page
    {
        if ($page->trashed()) {
            throw new WikiException('Страница в корзине');
        }
        $space ??= $parent !== null ? $parent->space : $page->space;
        $this->assertParent($space, $parent);
        if ($parent !== null && ($parent->id === $page->id || in_array($parent->id, $this->descendantIds($page), true))) {
            throw new WikiException('Нельзя переместить страницу внутрь неё самой');
        }

        return DB::transaction(function () use ($page, $parent, $space, $position, $user): Page {
            $fromSpace = $page->space_id;
            $fromParent = $page->parent_id;
            $subtree = [$page->id, ...$this->descendantIds($page, withTrashed: true)];

            if ($space->id !== $fromSpace) {
                foreach (Page::withTrashed()->whereIn('id', $subtree)->orderBy('id')->get() as $node) {
                    $node->forceFill([
                        'space_id' => $space->id,
                        'slug' => $this->uniqueSlug($space->id, $node->slug, $node->id),
                    ])->save();
                }
                Space::query()->whereKey($fromSpace)->whereIn('home_page_id', $subtree)->update(['home_page_id' => null]);
                $page->refresh();
            }

            $siblings = $this->siblings($space->id, $parent?->id, $page->id);
            $position = $position === null ? count($siblings) : max(0, min($position, count($siblings)));
            array_splice($siblings, $position, 0, [$page->id]);

            $page->forceFill(['parent_id' => $parent?->id, 'updated_by' => UserKey::of($user)])->save();
            $this->renumber($siblings);
            if ($fromSpace !== $space->id || $fromParent !== $parent?->id) {
                $this->renumber($this->siblings($fromSpace, $fromParent));
            }
            $page->refresh();
            // Inherited view restrictions follow the new ancestors.
            $this->restrictions->flush();

            $this->events->dispatch(new PageMoved($page, $fromSpace, $fromParent, $subtree, UserKey::of($user)));

            return $page;
        });
    }

    /**
     * Copies a page (and, by default, its subtree) under a new parent. Each
     * copy starts with one version holding the source's current body.
     */
    public function copy(Page $page, ?Page $parent, ?Space $space = null, bool $withDescendants = true, ?Authenticatable $user = null, ?string $title = null): Page
    {
        if ($page->trashed()) {
            throw new WikiException('Страница в корзине');
        }
        $space ??= $parent !== null ? $parent->space : $page->space;
        $this->assertParent($space, $parent);
        if ($withDescendants && $parent !== null && ($parent->id === $page->id || in_array($parent->id, $this->descendantIds($page), true))) {
            throw new WikiException('Нельзя скопировать страницу с подстраницами внутрь неё самой');
        }

        return DB::transaction(function () use ($page, $parent, $space, $withDescendants, $user, $title): Page {
            return $this->copyNode($page, $parent, $space, $withDescendants, $user, $title);
        });
    }

    /**
     * Moves the page and its live subtree to the trash as one batch.
     *
     * @return list<int> the trashed page ids
     */
    public function trash(Page $page, ?Authenticatable $user = null): array
    {
        if ($page->trashed()) {
            throw new WikiException('Страница уже в корзине');
        }

        return DB::transaction(function () use ($page, $user): array {
            $batch = (string) Str::uuid();
            $ids = [$page->id, ...$this->descendantIds($page)];
            Page::query()->whereIn('id', $ids)->update([
                'trash_batch' => $batch,
                'deleted_at' => now(),
                'updated_by' => UserKey::of($user),
            ]);
            Space::withTrashed()->whereKey($page->space_id)->whereIn('home_page_id', $ids)->update(['home_page_id' => null]);
            $page->refresh();

            $this->events->dispatch(new PageDeleted($page, $ids, UserKey::of($user)));

            return $ids;
        });
    }

    /**
     * Restores the trash batch the page belongs to. The batch's root goes
     * back under its parent, or to the root of the space when the parent is
     * gone.
     *
     * @return list<int> the restored page ids
     */
    public function restore(Page $page, ?Authenticatable $user = null): array
    {
        if (! $page->trashed() || $page->trash_batch === null) {
            throw new WikiException('Страница не в корзине');
        }

        return DB::transaction(function () use ($page, $user): array {
            $ids = Cast::ints(Page::onlyTrashed()->where('trash_batch', $page->trash_batch)->pluck('id'));
            Page::onlyTrashed()->whereIn('id', $ids)->update(['deleted_at' => null, 'trash_batch' => null, 'updated_by' => UserKey::of($user)]);

            $root = $page;
            $roots = Page::query()->whereIn('id', $ids)->get()->filter(static fn (Page $p): bool => ! in_array($p->parent_id, $ids, true));
            foreach ($roots as $candidate) {
                $parent = $candidate->parent_id === null ? null : Page::query()->find($candidate->parent_id);
                if ($candidate->parent_id !== null && ($parent === null || $parent->space_id !== $candidate->space_id)) {
                    $candidate->forceFill(['parent_id' => null, 'position' => $this->nextPosition($candidate->space_id, null)])->save();
                }
                $root = $candidate;
            }
            $root->refresh();
            $this->restrictions->flush();

            $this->events->dispatch(new PageRestored($root, $ids, UserKey::of($user)));

            return $ids;
        });
    }

    public function archive(Page $page, bool $archived = true): Page
    {
        $page->forceFill(['archived_at' => $archived ? now() : null])->save();

        return $page;
    }

    public function archiveSpace(Space $space, bool $archived = true): Space
    {
        $space->forceFill(['archived_at' => $archived ? now() : null])->save();

        return $space;
    }

    public function setHomePage(Space $space, ?Page $page): Space
    {
        if ($page !== null && ($page->space_id !== $space->id || $page->trashed())) {
            throw new WikiException('Домашняя страница должна быть в этом пространстве');
        }
        $space->forceFill(['home_page_id' => $page?->id])->save();

        return $space;
    }

    /**
     * Ids of all descendants, breadth first.
     *
     * @return list<int>
     */
    public function descendantIds(Page $page, bool $withTrashed = false): array
    {
        $all = [];
        $level = [$page->id];
        // A corrupted tree with a cycle must not loop forever.
        $seen = [$page->id => true];
        while ($level !== []) {
            $query = $withTrashed ? Page::withTrashed() : Page::query();
            $next = [];
            foreach (Cast::ints($query->whereIn('parent_id', $level)->pluck('id')) as $id) {
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $next[] = $id;
                }
            }
            array_push($all, ...$next);
            $level = $next;
        }

        return $all;
    }

    /**
     * The ancestors of a page, the root first.
     *
     * @return list<Page>
     */
    public function ancestors(Page $page): array
    {
        $chain = [];
        $seen = [$page->id => true];
        $parentId = $page->parent_id;
        while ($parentId !== null && ! isset($seen[$parentId])) {
            $parent = Page::query()->find($parentId);
            if ($parent === null) {
                break;
            }
            $seen[$parentId] = true;
            array_unshift($chain, $parent);
            $parentId = $parent->parent_id;
        }

        return $chain;
    }

    /**
     * The live pages of a space as a nested tree, siblings in their order.
     *
     * @return list<TreeNode>
     */
    public function tree(Space $space): array
    {
        $pages = Page::query()->where('space_id', $space->id)
            ->orderBy('position')->orderBy('id')
            ->get(['id', 'space_id', 'parent_id', 'position', 'kind', 'title', 'slug', 'archived_at']);

        $byParent = [];
        $ids = [];
        foreach ($pages as $page) {
            $ids[$page->id] = true;
        }
        foreach ($pages as $page) {
            // A page whose parent is not live shows at the root.
            $parent = $page->parent_id !== null && isset($ids[$page->parent_id]) ? $page->parent_id : 0;
            $byParent[$parent][] = $page;
        }

        return $this->build($byParent, 0, 0);
    }

    /**
     * The tree without the pages the user's view restrictions hide (and
     * hence without their subtrees): what a space screen may show.
     *
     * @return list<TreeNode>
     */
    public function visibleTree(Space $space, ?Authenticatable $user): array
    {
        $hidden = array_flip($this->restrictions->hiddenPageIds($user));

        return $hidden === [] ? $this->tree($space) : self::without($this->tree($space), $hidden);
    }

    public function uniqueSlug(int $spaceId, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);
        $base = $base === '' ? 'page' : mb_substr($base, 0, 180);
        $candidate = $base;
        for ($n = 2; ; $n++) {
            $taken = Page::withTrashed()->where('space_id', $spaceId)->where('slug', $candidate)
                ->when($ignoreId !== null, static fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists();
            if (! $taken) {
                return $candidate;
            }
            $candidate = $base.'-'.$n;
        }
    }

    /**
     * @param  array<int, list<Page>>  $byParent
     * @return list<TreeNode>
     */
    private function build(array $byParent, int $parent, int $depth): array
    {
        if ($depth > 100) {
            return [];
        }
        $nodes = [];
        foreach ($byParent[$parent] ?? [] as $page) {
            $nodes[] = new TreeNode($page, $depth, $this->build($byParent, $page->id, $depth + 1));
        }

        return $nodes;
    }

    /**
     * @param  list<TreeNode>  $nodes
     * @param  array<int, int>  $hidden
     * @return list<TreeNode>
     */
    private static function without(array $nodes, array $hidden): array
    {
        $out = [];
        foreach ($nodes as $node) {
            if (! isset($hidden[$node->page->id])) {
                $out[] = new TreeNode($node->page, $node->depth, self::without($node->children, $hidden));
            }
        }

        return $out;
    }

    private function copyNode(Page $source, ?Page $parent, Space $space, bool $deep, ?Authenticatable $user, ?string $title): Page
    {
        $children = $deep ? $source->children()->get() : [];
        $sourceRef = $source->space->key.'/'.$source->slug;
        $title = PageEditor::title($title ?? $source->title);
        $copy = Page::query()->create([
            'space_id' => $space->id,
            'parent_id' => $parent?->id,
            'position' => $this->nextPosition($space->id, $parent?->id),
            'kind' => $source->kind,
            'title' => $title,
            'slug' => $this->uniqueSlug($space->id, $source->slug),
            'created_by' => UserKey::of($user),
            'updated_by' => UserKey::of($user),
        ]);
        $copy->setRelation('space', $space);
        $number = $source->currentVersion->number ?? 0;
        $this->editor->append($copy, $title, $source->body(), $user, (string) __('Копия :ref, версия :number', ['ref' => $sourceRef, 'number' => $number]));

        foreach (PageLabel::query()->where('page_id', $source->id)->pluck('label') as $label) {
            PageLabel::query()->create(['page_id' => $copy->id, 'label' => Cast::string($label)]);
        }

        foreach ($children as $child) {
            $this->copyNode($child, $copy, $space, true, $user, null);
        }

        return $copy;
    }

    private function assertParent(Space $space, ?Page $parent): void
    {
        if ($parent === null) {
            return;
        }
        if ($parent->trashed()) {
            throw new WikiException('Родительская страница в корзине');
        }
        if ($parent->space_id !== $space->id) {
            throw new WikiException('Родительская страница в другом пространстве');
        }
    }

    private function nextPosition(int $spaceId, ?int $parentId): int
    {
        $max = Page::query()->where('space_id', $spaceId)
            ->when($parentId === null, static fn ($q) => $q->whereNull('parent_id'), static fn ($q) => $q->where('parent_id', $parentId))
            ->max('position');

        return $max === null ? 0 : Cast::int($max) + 1;
    }

    /**
     * @return list<int>
     */
    private function siblings(int $spaceId, ?int $parentId, ?int $except = null): array
    {
        return Cast::ints(Page::query()->where('space_id', $spaceId)
            ->when($parentId === null, static fn ($q) => $q->whereNull('parent_id'), static fn ($q) => $q->where('parent_id', $parentId))
            ->when($except !== null, static fn ($q) => $q->whereKeyNot($except))
            ->orderBy('position')->orderBy('id')
            ->pluck('id'));
    }

    /**
     * @param  list<int>  $ids
     */
    private function renumber(array $ids): void
    {
        foreach ($ids as $position => $id) {
            Page::withTrashed()->whereKey($id)->where('position', '!=', $position)->update(['position' => $position]);
        }
    }
}
