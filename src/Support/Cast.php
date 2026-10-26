<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

/**
 * Narrowing of loosely typed values: config entries, plucked columns and
 * panel payloads.
 */
final class Cast
{
    public static function int(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }

    public static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    public static function string(mixed $value, string $default = ''): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : $default;
    }

    public static function config(string $key, int $default): int
    {
        return self::int(config($key, $default), $default);
    }

    /**
     * @param  iterable<mixed>  $values
     * @return list<int>
     */
    public static function ints(iterable $values): array
    {
        $out = [];
        foreach ($values as $value) {
            if (is_numeric($value)) {
                $out[] = (int) $value;
            }
        }

        return $out;
    }

    /**
     * @param  iterable<mixed>  $values
     * @return list<string>
     */
    public static function strings(iterable $values): array
    {
        $out = [];
        foreach ($values as $value) {
            if (is_scalar($value)) {
                $out[] = (string) $value;
            }
        }

        return $out;
    }
}
