<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

enum ReviewStatus: string
{
    /** Waiting for votes. */
    case Open = 'open';

    /** The rule is met; the version is (or is about to be) published. */
    case Approved = 'approved';

    /** A reviewer asked for changes. */
    case ChangesRequested = 'changes_requested';

    /** Taken back by an editor. */
    case Withdrawn = 'withdrawn';

    /** A newer edit replaced the version under review. */
    case Superseded = 'superseded';
}
