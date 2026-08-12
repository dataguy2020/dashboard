<?php

declare(strict_types=1);

namespace MarylandEoc\Http;

final class QueryParameters
{
    /** @param list<string> $allowed */
    public static function choice(string $name, array $allowed, string $default): string
    {
        $value = strtolower(trim((string) ($_GET[$name] ?? $default)));
        return in_array($value, $allowed, true) ? $value : $default;
    }

    public static function zip(string $name = 'zip'): ?string
    {
        $value = trim((string) ($_GET[$name] ?? ''));
        return preg_match('/^\d{5}$/D', $value) === 1 ? $value : null;
    }

    public static function nonNegativeInt(string $name, int $default = 0): int
    {
        $value = filter_input(INPUT_GET, $name, FILTER_VALIDATE_INT);
        return $value === false || $value === null || $value < 0 ? $default : $value;
    }
}

