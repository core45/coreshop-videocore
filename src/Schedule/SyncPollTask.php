<?php

declare(strict_types=1);

namespace Core45\VideoCore\Schedule;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\ScheduledTask;
use Core45\VideoCore\Sync\SyncSettings;
use Core45\VideoCore\Webhooks\WebhookEventStore;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schema;

/**
 * Re-reads transitional videos (validating, queued, processing) every minute. It skips a run while
 * webhooks are enabled, a video event first received in the last ten minutes was handled, and no video
 * refresh failed (`deferred` or `failed`) in those ten minutes; the safety net stays on.
 */
final class SyncPollTask implements ScheduledTask
{
    private const int WEBHOOK_QUIET_MINUTES = 10;

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('videocore:sync-poll')
            ->everyMinute()
            ->name('videocore:sync-poll')
            ->withoutOverlapping(5)
            ->onOneServer()
            ->when(static fn (): bool => SyncSettings::isConfigured() && ! self::webhooksAreCoveringVideos());
    }

    /**
     * True while webhooks are enabled, a video event first received in the last ten minutes was handled
     * and no video refresh failed in that time: the poll may then skip this run. Any other state,
     * including a missing table, runs the poll as always. A failure counts by when it happened
     * (`processed_at`), so a redelivered old event that failed now still turns the poll back on.
     */
    private static function webhooksAreCoveringVideos(): bool
    {
        if (! WebhookSettings::active() || ! Schema::hasTable(WebhookEventStore::TABLE)) {
            return false;
        }

        $store = resolve(WebhookEventStore::class);
        $since = CarbonImmutable::now()->subMinutes(self::WEBHOOK_QUIET_MINUTES);
        $lastAccepted = $store->lastAcceptedAt(videoEventsOnly: true);

        if (! $lastAccepted instanceof CarbonImmutable || ! $lastAccepted->greaterThan($since)) {
            return false;
        }

        $lastFailure = $store->lastFailedRefreshAt();

        return ! $lastFailure instanceof CarbonImmutable || $lastFailure->lessThanOrEqualTo($since);
    }
}
