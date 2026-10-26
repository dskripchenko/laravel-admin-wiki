<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Panel\Screens;

use Dskripchenko\LaravelAdmin\Permission\PermissionCheck;
use Dskripchenko\LaravelAdmin\Resource\ActionFailedException;
use Dskripchenko\LaravelAdmin\Screen\Screen;
use Dskripchenko\LaravelAdminWiki\Access\PageAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\PageUrlGenerator;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Panel\Support\Actor;
use Dskripchenko\LaravelAdminWiki\Permissions;
use Illuminate\Contracts\Auth\Authenticatable;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Shared plumbing of the wiki screens: the current user, access checks and
 * turning the services' refusals into panel errors.
 *
 * Every command method checks both the panel permission and WikiAccess
 * itself: the actions in a modal's footer are not found by the core's
 * action lookup, so their permission() alone would not guard the method.
 */
abstract class WikiScreen extends Screen
{
    public function permission(): string
    {
        return Permissions::VIEW;
    }

    protected function user(): ?Authenticatable
    {
        return Actor::user();
    }

    protected function access(): WikiAccess
    {
        return app(WikiAccess::class);
    }

    /**
     * The access path for pages: WikiAccess plus the pack's narrower rules.
     */
    protected function pageAccess(): PageAccess
    {
        return app(PageAccess::class);
    }

    protected function urls(): PageUrlGenerator
    {
        return app(PageUrlGenerator::class);
    }

    protected function canEdit(Space|Page $target): bool
    {
        return PermissionCheck::allows(Permissions::EDIT) && $this->pageAccess()->canEdit($this->user(), $target);
    }

    protected function assertCanEdit(Space|Page $target): Authenticatable
    {
        $user = $this->user();
        if ($user === null || ! $this->canEdit($target)) {
            throw new HttpException(403, (string) __('Нет права на правку в этом пространстве'));
        }

        return $user;
    }

    protected function assertCanAdminister(Space $space): Authenticatable
    {
        $user = $this->user();
        if ($user === null || ! PermissionCheck::allows(Permissions::MANAGE) || ! $this->access()->canAdminister($user, $space)) {
            throw new HttpException(403, (string) __('Нет права на управление пространством'));
        }

        return $user;
    }

    /**
     * Runs a service call, turning its refusal into the panel's error.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    protected function attempt(callable $call): mixed
    {
        try {
            return $call();
        } catch (WikiException $e) {
            throw new ActionFailedException($e->translated(), previous: $e);
        }
    }

    /**
     * A space by key, when the user may see it.
     */
    protected function visibleSpace(string $key): ?Space
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9]{0,31}$/', $key) !== 1) {
            return null;
        }

        return Space::query()->visibleTo($this->user())->where('key', strtoupper($key))->first();
    }

    /**
     * A live page by id, when the user may see its space.
     */
    protected function visiblePage(mixed $id): ?Page
    {
        if (! is_numeric($id)) {
            return null;
        }

        return Page::query()->visibleTo($this->user())->with('space')->find((int) $id);
    }

    protected static function queryString(string $key): string
    {
        $value = request()->query($key);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * A value of the method's payload; also what modal fields send.
     */
    protected static function input(string $key): mixed
    {
        return request()->input('payload.'.$key);
    }

    protected static function datetime(?\DateTimeInterface $at): ?string
    {
        return $at?->format(DATE_ATOM);
    }
}
