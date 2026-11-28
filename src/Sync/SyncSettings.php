<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

/**
 * Reads the sync settings from `config('videocore.sync')` with defaults, so a missing key never breaks.
 */
final class SyncSettings
{
    public static function isConfigured(): bool
    {
        return self::filled(config('videocore.url')) && self::filled(config('videocore.api_key'));
    }

    /**
     * Minutes between incremental runs that a cron expression can fire evenly: the divisors of 60 below
     * an hour, then whole hours that divide a day.
     */
    public const array ALLOWED_INTERVALS = [1, 2, 3, 4, 5, 6, 10, 12, 15, 20, 30, 60, 120, 180, 240, 360, 480, 720, 1440];

    /**
     * The configured value, clamped to 1 to 1440 and not yet snapped.
     */
    public static function configuredIntervalMinutes(): int
    {
        return min(1440, max(1, (int) config('videocore.sync.interval_minutes', 5)));
    }

    /**
     * The interval the scheduler really uses: the configured one snapped to the nearest allowed value
     * (a tie goes to the shorter interval).
     */
    public static function intervalMinutes(): int
    {
        $configured = self::configuredIntervalMinutes();
        $nearest = self::ALLOWED_INTERVALS[0];

        foreach (self::ALLOWED_INTERVALS as $allowed) {
            if (abs($allowed - $configured) < abs($nearest - $configured)) {
                $nearest = $allowed;
            }
        }

        return $nearest;
    }

    /**
     * Cron expression for "every N minutes" with N from `intervalMinutes()`: a step expression below
     * an hour, every N/60 hours above.
     */
    public static function incrementalCron(): string
    {
        $minutes = self::intervalMinutes();

        if ($minutes < 60) {
            return '*/'.$minutes.' * * * *';
        }

        return '0 */'.intdiv($minutes, 60).' * * *';
    }

    /**
     * Time of day of the nightly full reconciliation, `HH:MM`.
     */
    public static function fullAt(): string
    {
        $value = config('videocore.sync.full_at', '03:17');

        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : '03:17';
    }

    /** Default time budget, in seconds, of a scheduled or CLI sync and of `videocore:adopt`. */
    public const int DEFAULT_MAX_SECONDS = 1500;

    /**
     * Seconds a scheduled or CLI sync (and the sync of `videocore:adopt`) may spend before it stops as a
     * partial `time_budget` run that keeps its progress (`videocore.sync.max_seconds`, 1500). Checked between
     * pages, so one page more may still run. 0 stops after the first page.
     */
    public static function maxSeconds(): int
    {
        return max(0, (int) config('videocore.sync.max_seconds', self::DEFAULT_MAX_SECONDS));
    }

    private static function filled(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
