<?php

declare(strict_types=1);

namespace Core45\VideoCore\Schedule;

use Core45\VideoCore\Contracts\ScheduledTask;
use Core45\VideoCore\Sync\SyncSettings;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Incremental sync every `videocore.sync.interval_minutes`; does nothing while the package is not configured.
 */
final class SyncIncrementalTask implements ScheduledTask
{
    public function schedule(Schedule $schedule): void
    {
        $schedule->command('videocore:sync')
            ->cron(SyncSettings::incrementalCron())
            ->name('videocore:sync')
            ->withoutOverlapping(30)
            ->onOneServer()
            ->when(SyncSettings::isConfigured(...));
    }
}
