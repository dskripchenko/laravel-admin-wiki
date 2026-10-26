<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

/**
 * Where a comment thread stands against the current version.
 */
enum AnchorStatus: string
{
    /** Its quote was found in the current version. */
    case Anchored = 'anchored';

    /** Its quote is no longer in the current version. */
    case Orphaned = 'orphaned';

    /** A comment on the page as a whole, without a quote. */
    case Page = 'page';
}
