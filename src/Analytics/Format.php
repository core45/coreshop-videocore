<?php

declare(strict_types=1);

namespace Core45\VideoCore\Analytics;

use Core45\VideoCore\Support\ByteFormatter;

/**
 * Pure number formatting for analytics views, the European way: space as thousands separator,
 * comma as decimal separator. A null figure stays null so a view can show a dash, never 0.
 */
final class Format
{
    public static function integer(int $n): string
    {
        return number_format($n, 0, ',', ' ');
    }

    public static function percent(?float $v): ?string
    {
        return $v === null ? null : number_format($v, 2, ',', ' ').' %';
    }

    public static function decimal(?float $v): ?string
    {
        return $v === null ? null : number_format($v, 2, ',', ' ');
    }

    /**
     * "2 h 05 min", "35 min", "< 1 min" for 1-59 seconds, "0 min" for 0.
     */
    public static function duration(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds === 0) {
            return '0 min';
        }

        if ($seconds < 60) {
            return '< 1 min';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours === 0) {
            return $minutes.' min';
        }

        return $hours.' h '.str_pad((string) $minutes, 2, '0', STR_PAD_LEFT).' min';
    }

    /**
     * The change from $previous to $current as a signed percent with one decimal ("+12,5 %",
     * "-3,0 %"), "0,0 %" when it rounds to no change, null when $previous is 0.
     */
    public static function change(int|float $current, int|float $previous): ?string
    {
        if ($previous == 0) {
            return null;
        }

        $percent = round(($current - $previous) / abs($previous) * 100, 1);

        if ($percent === 0.0) {
            return '0,0 %';
        }

        return ($percent > 0 ? '+' : '').number_format($percent, 1, ',', ' ').' %';
    }

    public static function bytes(int $n): string
    {
        return ByteFormatter::format($n);
    }
}
