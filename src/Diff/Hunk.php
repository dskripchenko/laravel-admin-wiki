<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Diff;

final class Hunk
{
    /**
     * @param  list<DiffLine>  $lines
     */
    public function __construct(
        public readonly int $oldStart,
        public readonly int $oldCount,
        public readonly int $newStart,
        public readonly int $newCount,
        public readonly array $lines,
    ) {}

    public function header(): string
    {
        return sprintf('@@ -%s +%s @@', self::range($this->oldStart, $this->oldCount), self::range($this->newStart, $this->newCount));
    }

    /**
     * @return array{old_start: int, old_count: int, new_start: int, new_count: int, header: string, lines: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'old_start' => $this->oldStart,
            'old_count' => $this->oldCount,
            'new_start' => $this->newStart,
            'new_count' => $this->newCount,
            'header' => $this->header(),
            'lines' => array_map(static fn (DiffLine $line): array => $line->toArray(), $this->lines),
        ];
    }

    private static function range(int $start, int $count): string
    {
        return $count === 1 ? (string) $start : $start.','.$count;
    }
}
