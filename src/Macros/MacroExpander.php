<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Macros;

use Dskripchenko\LaravelAdminWiki\Exceptions\WikiException;
use Dskripchenko\LaravelAdminWiki\Rendering\Markdown;

/**
 * Expands macros in Markdown text, leaving fenced code, code spans, links
 * (text and target) and URLs untouched. Unknown `{{names}}` stay as they are.
 *
 * Replacements go through placeholders made of private-use characters, so
 * the output of one macro is never matched again by another.
 */
final class MacroExpander
{
    private const CALL = '/\{\{\s*([A-Za-z][\w.-]*)\s*(?::\s*(.*?))?\s*\}\}/u';

    private const BLOCK_CALL = '/^\s*\{\{\s*([A-Za-z][\w.-]*)\s*(?::\s*(.*?))?\s*\}\}\s*$/u';

    private const PROTECTED = '/(`[^`\n]*`|!?\[[^\]\n]*\]\([^)\n]*\)|<[A-Za-z][A-Za-z0-9+.-]*:[^>\s]*>|\bhttps?:\/\/[^\s<>()\[\]]+)/u';

    public function __construct(private readonly MacroRegistry $registry) {}

    public function expand(string $markdown, RenderContext $context): string
    {
        $out = [];
        $fence = null;
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown)) as $line) {
            if ($fence !== null) {
                $out[] = $line;
                if (preg_match('/^ {0,3}'.preg_quote($fence, '/').'+\s*$/', $line) === 1) {
                    $fence = null;
                }

                continue;
            }
            if (preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $m) === 1) {
                $fence = $m[1];
                $out[] = $line;

                continue;
            }
            if (preg_match(self::BLOCK_CALL, $line, $m) === 1 && $this->registry->get($m[1]) !== null) {
                $out[] = $this->call($m[1], ($m[2] ?? '') === '' ? null : $m[2], true, $line, $markdown, $context);

                continue;
            }
            $out[] = $this->inline($line, $markdown, $context);
        }

        return implode("\n", $out);
    }

    private function inline(string $line, string $document, RenderContext $context): string
    {
        if (! str_contains($line, '{{') && $this->registry->patterns() === []) {
            return $line;
        }
        $parts = preg_split(self::PROTECTED, $line, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$line];
        $result = '';
        foreach ($parts as $index => $part) {
            $result .= $index % 2 === 1 ? $part : $this->expandText($part, $document, $context);
        }

        return $result;
    }

    private function expandText(string $text, string $document, RenderContext $context): string
    {
        /** @var list<string> $slots */
        $slots = [];
        $text = (string) preg_replace_callback(self::CALL, function (array $m) use (&$slots, $document, $context): string {
            if ($this->registry->get($m[1]) === null) {
                return $m[0];
            }
            $slots[] = $this->call($m[1], ($m[2] ?? '') === '' ? null : $m[2], false, $m[0], $document, $context);

            return self::slot(count($slots) - 1);
        }, $text);

        foreach ($this->registry->patterns() as $macro) {
            $text = (string) preg_replace_callback($macro->pattern(), function (array $m) use (&$slots, $macro, $context): string {
                try {
                    $slots[] = $macro->replace($m, $context);
                } catch (\Throwable $e) {
                    report($e);
                    $slots[] = $m[0];
                }

                return self::slot(count($slots) - 1);
            }, $text);
        }

        if ($slots === []) {
            return $text;
        }

        return (string) preg_replace_callback('/\x{F8F0}([\x{F8E0}-\x{F8E9}]+)\x{F8F1}/u', static function (array $m) use ($slots): string {
            $digits = '';
            foreach (mb_str_split($m[1]) as $char) {
                $digits .= (string) (mb_ord($char) - 0xF8E0);
            }

            return $slots[(int) $digits] ?? '';
        }, $text);
    }

    private function call(string $name, ?string $argument, bool $block, string $raw, string $document, RenderContext $context): string
    {
        $macro = $this->registry->get($name);
        if ($macro === null) {
            return $raw;
        }
        try {
            return $macro->expand(new MacroCall(strtolower($name), $argument, $block, $raw, $document, $this), $context);
        } catch (WikiException $e) {
            return Markdown::warning($e->translated(), $block);
        } catch (\Throwable $e) {
            report($e);

            return Markdown::warning((string) __('Макрос :name не выполнен', ['name' => $name]), $block);
        }
    }

    private static function slot(int $index): string
    {
        $encoded = '';
        foreach (str_split((string) $index) as $digit) {
            $encoded .= mb_chr(0xF8E0 + (int) $digit);
        }

        return "\u{F8F0}".$encoded."\u{F8F1}";
    }
}
