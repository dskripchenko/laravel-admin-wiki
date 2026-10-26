<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Contracts\GroupResolver;
use Dskripchenko\LaravelAdminWiki\Enums\RestrictionType;
use Dskripchenko\LaravelAdminWiki\Events\PageRestrictionsChanged;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageRestriction;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Support\Cast;
use Dskripchenko\LaravelAdminWiki\Support\UserKey;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Page restrictions, as in Confluence: a page may name who may view it and
 * who may edit it. Subjects are `user:<id>` and `group:<name>` (groups come
 * from the host's GroupResolver).
 *
 * - A view restriction applies to the page and all its descendants; with
 *   several restricted ancestors the user must pass each of them.
 * - An edit restriction applies to the page itself.
 * - Restrictions only narrow what WikiAccess allows — for everyone,
 *   space administrators included. Against locking a page away from
 *   everybody, the acting user is always kept in a list they set, and
 *   space administrators may list and lift the restrictions of their space
 *   (restricted()) without seeing the pages.
 *
 * The pages a user may not see are computed once per request and user:
 * the view restrictions are few, and their subtrees are walked level by
 * level. Page::visibleTo() turns them into a `NOT IN` filter, so lists and
 * pagination stay in SQL.
 */
class PageRestrictions
{
    public const MAX_SUBJECTS = 200;

    /** @var array<int, list<string>>|null page id → subjects of its view restriction */
    private ?array $viewLists = null;

    /** @var array<string, list<int>> user key → hidden page ids */
    private array $hidden = [];

    public function __construct(
        private readonly GroupResolver $groups,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Replaces the page's restriction of a type. An empty list lifts it.
     * The acting user is added when the list would leave them out.
     *
     * @param  iterable<mixed>  $subjects  `user:<id>`, `group:<name>`, or a bare user id
     * @return list<string> the subjects as stored
     */
    public function set(Page $page, RestrictionType $type, iterable $subjects, ?Authenticatable $actor = null): array
    {
        $list = [];
        foreach ($subjects as $subject) {
            $normalized = is_scalar($subject) ? self::subject((string) $subject) : null;
            if ($normalized !== null) {
                $list[$normalized] = $normalized;
            }
        }
        if ($list !== [] && $actor !== null && array_intersect($this->subjectsOf($actor), $list) === []) {
            $self = 'user:'.UserKey::of($actor);
            $list = [$self => $self] + $list;
        }
        if (count($list) > self::MAX_SUBJECTS) {
            throw new WikiException('Не больше :max участников в ограничении', ['max' => self::MAX_SUBJECTS]);
        }
        $list = array_values($list);

        return DB::transaction(function () use ($page, $type, $list, $actor): array {
            PageRestriction::query()->where('page_id', $page->id)->where('type', $type->value)->delete();
            foreach ($list as $subject) {
                PageRestriction::query()->create(['page_id' => $page->id, 'type' => $type, 'subject' => $subject]);
            }
            $this->flush();
            $pageIds = $type === RestrictionType::View ? [$page->id, ...$this->descendants([$page->id])] : [$page->id];
            $this->events->dispatch(new PageRestrictionsChanged($page, $type, $list, $pageIds, UserKey::of($actor)));

            return $list;
        });
    }

    /**
     * @return list<string>
     */
    public function subjects(Page $page, RestrictionType $type): array
    {
        return Cast::strings(PageRestriction::query()->where('page_id', $page->id)->where('type', $type->value)->orderBy('id')->pluck('subject'));
    }

    /**
     * The subjects a user answers to: `user:<id>` and their groups.
     *
     * @return list<string>
     */
    public function subjectsOf(?Authenticatable $user): array
    {
        $key = UserKey::of($user);
        if ($user === null || $key === null) {
            return [];
        }
        $out = ['user:'.$key];
        foreach ($this->groups->groupsOf($user) as $group) {
            $out[] = 'group:'.$group;
        }

        return $out;
    }

    public function canView(?Authenticatable $user, Page $page): bool
    {
        return ! in_array($page->id, $this->hiddenPageIds($user), true);
    }

    /**
     * Viewing it, and named by its edit restriction when it has one.
     */
    public function canEdit(?Authenticatable $user, Page $page): bool
    {
        if (! $this->canView($user, $page)) {
            return false;
        }
        $listed = $this->subjects($page, RestrictionType::Edit);

        return $listed === [] || array_intersect($this->subjectsOf($user), $listed) !== [];
    }

    /**
     * Ids of the pages (trashed ones included) hidden from the user by view
     * restrictions: the restricted pages they are not named in, and all
     * their descendants.
     *
     * @return list<int>
     */
    public function hiddenPageIds(?Authenticatable $user): array
    {
        $key = UserKey::of($user) ?? '';
        if (isset($this->hidden[$key])) {
            return $this->hidden[$key];
        }
        $lists = $this->viewLists();
        if ($lists === []) {
            return $this->hidden[$key] = [];
        }

        $mine = $this->subjectsOf($user);
        $denied = [];
        foreach ($lists as $pageId => $subjects) {
            if (array_intersect($mine, $subjects) === []) {
                $denied[] = $pageId;
            }
        }
        if ($denied === []) {
            return $this->hidden[$key] = [];
        }
        $hidden = array_values(array_unique([...$denied, ...$this->descendants($denied)]));
        sort($hidden);

        return $this->hidden[$key] = $hidden;
    }

    /**
     * The view restrictions a page is under — its own and its ancestors',
     * nearest first. A user must pass every one of them. For search
     * indexes storing who may find a page; empty when anyone who sees the
     * space may see the page.
     *
     * @return list<array{page_id: int, subjects: list<string>}>
     */
    public function viewRestrictions(Page $page): array
    {
        $lists = $this->viewLists();
        if ($lists === []) {
            return [];
        }
        $out = [];
        $seen = [];
        $id = $page->id;
        $parentId = $page->parent_id;
        while ($id !== null && ! isset($seen[$id])) {
            $seen[$id] = true;
            if (isset($lists[$id])) {
                $out[] = ['page_id' => $id, 'subjects' => $lists[$id]];
            }
            $id = $parentId;
            $parentId = $id === null ? null : Cast::nullableInt(Page::withTrashed()->whereKey($id)->value('parent_id'));
        }

        return $out;
    }

    /**
     * The restricted pages of a space (trashed ones included) with their
     * lists — for its administrators, who may lift them.
     *
     * @return list<array{page_id: int, title: string, view: list<string>, edit: list<string>}>
     */
    public function restricted(Space $space): array
    {
        $rows = PageRestriction::query()
            ->whereIn('page_id', Page::withTrashed()->where('space_id', $space->id)->select('id'))
            ->orderBy('id')->get(['page_id', 'type', 'subject']);
        $byPage = [];
        foreach ($rows as $row) {
            $byPage[$row->page_id][$row->type->value][] = $row->subject;
        }
        $titles = Page::withTrashed()->whereIn('id', array_keys($byPage))->pluck('title', 'id');
        $out = [];
        foreach ($byPage as $pageId => $lists) {
            $out[] = [
                'page_id' => $pageId,
                'title' => Cast::string($titles[$pageId] ?? ''),
                'view' => $lists[RestrictionType::View->value] ?? [],
                'edit' => $lists[RestrictionType::Edit->value] ?? [],
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['title'], $b['title']));

        return $out;
    }

    /**
     * Forgets what was computed in this request.
     */
    public function flush(): void
    {
        $this->viewLists = null;
        $this->hidden = [];
    }

    /**
     * `user:<id>`, `group:<name>`, or a bare user id; null for anything else.
     */
    public static function subject(string $subject): ?string
    {
        $subject = trim($subject);
        if ($subject === '') {
            return null;
        }
        [$type, $value] = str_contains($subject, ':') ? explode(':', $subject, 2) : ['user', $subject];
        $type = strtolower(trim($type));
        $value = trim($value);
        if (! in_array($type, ['user', 'group'], true) || $value === '' || mb_strlen($value) > 180) {
            return null;
        }

        return $type.':'.$value;
    }

    /**
     * @return array<int, list<string>>
     */
    private function viewLists(): array
    {
        if ($this->viewLists === null) {
            $lists = [];
            foreach (PageRestriction::query()->where('type', RestrictionType::View->value)->orderBy('id')->get(['page_id', 'subject']) as $row) {
                $lists[$row->page_id][] = $row->subject;
            }
            $this->viewLists = $lists;
        }

        return $this->viewLists;
    }

    /**
     * Descendants of the pages, trashed ones included, level by level.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function descendants(array $ids): array
    {
        $all = [];
        $seen = array_fill_keys($ids, true);
        $level = $ids;
        while ($level !== []) {
            $next = [];
            foreach (array_chunk($level, 500) as $chunk) {
                foreach (Cast::ints(Page::withTrashed()->whereIn('parent_id', $chunk)->pluck('id')) as $id) {
                    if (! isset($seen[$id])) {
                        $seen[$id] = true;
                        $next[] = $id;
                    }
                }
            }
            array_push($all, ...$next);
            $level = $next;
        }

        return $all;
    }
}
