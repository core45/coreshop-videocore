<?php

declare(strict_types=1);

namespace Core45\VideoCore\Schedule;

use Core45\VideoCore\Contracts\ScheduledTask;
use Core45\VideoCore\Webhooks\WebhookEventStore;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schema;

/**
 * Deletes received webhook events older than 30 days, daily. The sender's retry horizon is about
 * 27.4 hours, so a month of ids is far more than the duplicate guard needs.
 */
final class PruneWebhookEventsTask implements ScheduledTask
{
    public function schedule(Schedule $schedule): void
    {
        $schedule->call(static function (): void {
            resolve(WebhookEventStore::class)->prune(WebhookSettings::RETENTION_DAYS);
        })
            ->dailyAt('03:47')
            ->name('videocore:webhooks-prune')
            ->withoutOverlapping(30)
            ->onOneServer()
            ->when(static fn (): bool => Schema::hasTable(WebhookEventStore::TABLE));
    }
}
