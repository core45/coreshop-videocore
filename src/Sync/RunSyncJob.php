<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;

/**
 * An incremental sync on the queue, for the admin "Sync now" button on hosts with a real queue.
 *
 * The run gets a time budget safely below the job timeout, so a long backlog stops cleanly (progress kept,
 * lock released) instead of the worker killing the job and leaving the sync lock held until it expires.
 */
#[Timeout(RunSyncJob::TIMEOUT_SECONDS)]
#[Tries(1)]
final class RunSyncJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** The queue timeout; keep it equal to the literal in the attribute above (a test asserts it). */
    public const int TIMEOUT_SECONDS = 600;

    /** The sync time budget: the page in flight (about 22 s with the retry) still finishes inside the timeout. */
    public const int BUDGET_SECONDS = 540;

    public function handle(VideoSynchronizer $synchronizer): void
    {
        $synchronizer->run(SyncMode::Incremental, self::BUDGET_SECONDS);
    }
}
