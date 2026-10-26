<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Exceptions;

use Dskripchenko\LaravelAdminWiki\Diff\MergeResult;
use Dskripchenko\LaravelAdminWiki\Models\Page;
use Dskripchenko\LaravelAdminWiki\Models\PageVersion;

/**
 * The edit was based on a version that is no longer current and the
 * three-way merge with the current version left conflicts.
 */
final class EditConflict extends WikiException
{
    public function __construct(
        public readonly Page $page,
        public readonly ?PageVersion $base,
        public readonly PageVersion $current,
        public readonly string $submitted,
        public readonly MergeResult $merge,
    ) {
        parent::__construct('Страницу изменили, пока вы её редактировали: :count конфликт(ов) слияния', ['count' => count($merge->conflicts)]);
    }

    /**
     * Both sides and the merge attempt, for an API response or a resolution
     * screen.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'page_id' => $this->page->id,
            'base_version' => $this->base?->number,
            'current_version' => $this->current->number,
            'current_version_id' => $this->current->id,
            'base' => $this->base->body ?? '',
            'theirs' => $this->current->body,
            'ours' => $this->submitted,
            'merge' => $this->merge->toArray(),
        ];
    }
}
