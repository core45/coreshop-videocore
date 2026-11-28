<?php

declare(strict_types=1);

namespace Core45\VideoCore\Schedule;

use Core45\VideoCore\Contracts\ScheduledTask;
use Core45\VideoCore\Sync\SyncSettings;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Nightly full reconciliation at `videocore.sync.full_at` (default 03:17).
 */
final class SyncFullTask implements ScheduledTask
{
    public function schedule(Schedule $schedule): void
    {
        $schedule->command('videocore:sync --full')
            ->dailyAt(SyncSettings::fullAt())
            ->name('videocore:sync-full')
            ->withoutOverlapping(120)
            ->onOneServer()
            ->when(SyncSettings::isConfigured(...));
    }
}
