<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Access;

use Dskripchenko\LaravelAdminWiki\Contracts\ContributionAccess;
use Dskripchenko\LaravelAdminWiki\Contracts\WikiAccess;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Dskripchenko\LaravelAdminWiki\Services\PageRestrictions;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The pack's single access path for one page: the host's WikiAccess for
 * the space, then the narrower rules on top of it.
 *
 * Screens, macros and services ask this class, never WikiAccess directly,
 * so a rule added here (page restrictions, contributions) applies
 * everywhere at once.
 */
class PageAccess
{
    public function __construct(
        private readonly WikiAccess $access,
        private readonly PageRestrictions $restrictions,
    ) {}

    public function wikiAccess(): WikiAccess
    {
        return $this->access;
    }

    public function canView(?Authenticatable $user, Page $page): bool
    {
        return $this->access->canView($user, $page->space) && $this->restrictions->canView($user, $page);
    }

    public function canEdit(?Authenticatable $user, Space|Page $target): bool
    {
        if ($target instanceof Space) {
            return $this->access->canEdit($user, $target);
        }

        return $this->access->canEdit($user, $target) && $this->restrictions->canEdit($user, $target);
    }

    /**
     * Suggest an edit (a change proposal) without the right to edit.
     */
    public function canPropose(?Authenticatable $user, Page $page): bool
    {
        if ($user === null || ! $this->canView($user, $page)) {
            return false;
        }

        return ! $this->access instanceof ContributionAccess || $this->access->canPropose($user, $page);
    }

    public function canComment(?Authenticatable $user, Page $page): bool
    {
        if ($user === null || ! $this->canView($user, $page)) {
            return false;
        }

        return ! $this->access instanceof ContributionAccess || $this->access->canComment($user, $page);
    }
}
