<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki;

/**
 * The panel permission keys of the pack. They gate the screens and actions;
 * the host's WikiAccess decides per space on top of them.
 *
 * `view` opens the wiki screens; `edit` creates, edits, publishes, moves,
 * copies, labels, trashes and restores pages; `manage` archives spaces and
 * sets their home page. The space list is a resource with the base key
 * `admin.wiki.spaces` (.view, .create, .update, .delete, ...); page templates
 * are the resource `admin.wiki.templates`.
 */
final class Permissions
{
    public const VIEW = 'admin.wiki.view';

    public const EDIT = 'admin.wiki.edit';

    public const MANAGE = 'admin.wiki.manage';

    public const SPACES = 'admin.wiki.spaces';

    public const TEMPLATES = 'admin.wiki.templates';
}
