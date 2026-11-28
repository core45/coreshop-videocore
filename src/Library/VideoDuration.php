<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

/**
 * Formats a video length: m:ss, or h:mm:ss from one hour on. A video without a length shows a dash.
 */
final class VideoDuration
{
    public static function format(?float $seconds): string
    {
        if ($seconds === null) {
            return '–';
        }

        $total = (int) round(max(0.0, $seconds));
        $hours = intdiv($total, 3600);
        $minutes = intdiv($total % 3600, 60);
        $rest = $total % 60;

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $rest)
            : sprintf('%02d:%02d', $minutes, $rest);
    }
}
