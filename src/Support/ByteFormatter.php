<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

/**
 * Formats byte counts for people, the European way: space as thousands separator, comma as decimal
 * separator, with a unit. Units step by 1024 and are labelled B, KB, MB, GB, TB (a limit of
 * 107374182400 bytes reads "100,00 GB", matching how plans are sold).
 */
final class ByteFormatter
{
    private const array UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

    public static function format(int $bytes): string
    {
        $value = (float) max(0, $bytes);
        $unit = 0;

        while ($value >= 1024 && $unit < count(self::UNITS) - 1) {
            $value /= 1024;
            $unit++;
        }

        $decimals = $unit === 0 ? 0 : 2;

        return number_format($value, $decimals, ',', ' ').' '.self::UNITS[$unit];
    }
}
