<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * Small conversions for analytics figures: a null stays null, never becomes 0.
 *
 * @internal
 */
final class Figure
{
    public static function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    public static function nullableFloat(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    public static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    public static function nullableBool(mixed $value): ?bool
    {
        return $value === null ? null : (bool) $value;
    }

    public static function lastPage(int $totalRows, int $perPage): int
    {
        return max(1, (int) ceil($totalRows / max(1, $perPage)));
    }
}
