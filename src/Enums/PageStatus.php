<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Enums;

/**
 * Where a page stands in its review process. The published version (the
 * page's current one) stays visible in every status.
 */
enum PageStatus: string
{
    /** It has a version nobody approved yet: a new page, or an edit of a published one under review rules. */
    case Draft = 'draft';

    /** That version waits for its reviewers. */
    case InReview = 'in_review';

    /** The current version is approved (or the space needs no review). */
    case Published = 'published';

    /** Nobody published or confirmed it for longer than the space's freshness period. */
    case Outdated = 'outdated';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::Draft->value => 'Черновик',
            self::InReview->value => 'На согласовании',
            self::Published->value => 'Опубликована',
            self::Outdated->value => 'Устарела',
        ];
    }
}
