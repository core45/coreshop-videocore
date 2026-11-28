<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;

/**
 * Small conversions shared by the value objects' fromArray() constructors.
 *
 * @internal
 */
final class Parse
{
    /**
     * Contract timestamps are ISO-8601 UTC with a Z suffix.
     */
    public static function timestamp(mixed $value): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $value, 'UTC');
    }

    public static function nullableTimestamp(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : self::timestamp($value);
    }

    public static function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    public static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
