<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Diff;

final class MergeResult
{
    /**
     * @param  string  $text  the merged text; with conflict markers when not clean
     * @param  list<array{base: string, ours: string, theirs: string}>  $conflicts
     */
    public function __construct(
        public readonly string $text,
        public readonly array $conflicts,
    ) {}

    public function isClean(): bool
    {
        return $this->conflicts === [];
    }

    /**
     * @return array{clean: bool, text: string, conflicts: list<array{base: string, ours: string, theirs: string}>}
     */
    public function toArray(): array
    {
        return ['clean' => $this->isClean(), 'text' => $this->text, 'conflicts' => $this->conflicts];
    }
}
