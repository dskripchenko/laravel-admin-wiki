<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Contracts;

use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\Space;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may see, edit and administer what. The host implements it (a
 * permission scheme, project membership, ...) and binds it in the container
 * or through `admin-wiki.access`.
 *
 * `$user` is null for an anonymous caller (a console command, a queued job
 * rendering a page): decide what such a caller may do.
 *
 * Implementations must be stateless between requests: under Octane and with
 * tenant schemas the same instance may serve many requests.
 */
interface WikiAccess
{
    public function canView(?Authenticatable $user, Space $space): bool;

    /**
     * Create, edit, publish, move, label, trash and restore pages. A page is
     * passed when the decision may depend on the page itself.
     */
    public function canEdit(?Authenticatable $user, Space|Page $target): bool;

    /**
     * Change the space itself: its name, description, home page, archive.
     */
    public function canAdminister(?Authenticatable $user, Space $space): bool;

    /**
     * Narrows a query of spaces to those the user may see. Must filter in
     * SQL (where clauses, joins, subqueries) — lists paginate on it and pages
     * are filtered with `whereIn(space_id, <this query>)`.
     *
     * @param  Builder<Space>  $query
     * @return Builder<Space>
     */
    public function scopeVisibleSpaces(Builder $query, ?Authenticatable $user): Builder;
}
