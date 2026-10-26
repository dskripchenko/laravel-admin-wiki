<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Diff;

/**
 * One line of a hunk. A removed line paired with an added one carries word
 * segments: `equal` parts plus `remove` (on the old line) or `add` (on the
 * new line) parts, for highlighting inside the line.
 */
final class DiffLine
{
    public const CONTEXT = 'context';

    public const ADD = 'add';

    public const REMOVE = 'remove';

    /**
     * @param  'context'|'add'|'remove'  $type
     * @param  list<array{type: 'equal'|'add'|'remove', text: string}>|null  $segments
     */
    public function __construct(
        public readonly string $type,
        public readonly ?int $oldNumber,
        public readonly ?int $newNumber,
        public readonly string $text,
        public readonly ?array $segments = null,
    ) {}

    /**
     * @param  list<array{type: 'equal'|'add'|'remove', text: string}>  $segments
     */
    public function withSegments(array $segments): self
    {
        return new self($this->type, $this->oldNumber, $this->newNumber, $this->text, $segments);
    }

    /**
     * @return array{type: string, old: int|null, new: int|null, text: string, segments: list<array{type: string, text: string}>|null}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'old' => $this->oldNumber,
            'new' => $this->newNumber,
            'text' => $this->text,
            'segments' => $this->segments,
        ];
    }
}
