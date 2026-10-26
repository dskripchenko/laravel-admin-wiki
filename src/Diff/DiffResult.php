<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Diff;

final class DiffResult
{
    /**
     * @param  list<Hunk>  $hunks
     */
    public function __construct(
        public readonly array $hunks,
        public readonly int $added,
        public readonly int $removed,
    ) {}

    public function isEmpty(): bool
    {
        return $this->hunks === [];
    }

    /**
     * The unified text form (`diff -u` style), with no markup at all.
     */
    public function unified(string $fromLabel = 'a', string $toLabel = 'b'): string
    {
        if ($this->hunks === []) {
            return '';
        }
        $out = ['--- '.$fromLabel, '+++ '.$toLabel];
        foreach ($this->hunks as $hunk) {
            $out[] = $hunk->header();
            foreach ($hunk->lines as $line) {
                $out[] = match ($line->type) {
                    DiffLine::ADD => '+',
                    DiffLine::REMOVE => '-',
                    default => ' ',
                }.$line->text;
            }
        }

        return implode("\n", $out)."\n";
    }

    /**
     * @return array{added: int, removed: int, hunks: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'added' => $this->added,
            'removed' => $this->removed,
            'hunks' => array_map(static fn (Hunk $hunk): array => $hunk->toArray(), $this->hunks),
        ];
    }
}
