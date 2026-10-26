<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Exceptions;

/**
 * A refusal on the merits: a move into the page's own subtree, a page that
 * is in the trash, an unknown version. The message is a source string the
 * panel translates.
 */
class WikiException extends \RuntimeException
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public function __construct(string $message, public readonly array $replace = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function translated(): string
    {
        $line = __($this->getMessage(), $this->replace);

        return is_string($line) ? $line : $this->getMessage();
    }
}
