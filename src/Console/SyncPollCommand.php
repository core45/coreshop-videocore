<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console;

use Core45\VideoCore\Sync\SyncOutcome;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * `videocore:sync-poll`: re-reads the videos that are still validating, queued or processing
 * (contract section 14 step 2). Scheduled every minute; prints nothing when there is nothing to poll.
 */
#[Description('Re-read VideoCore videos that are still being processed')]
#[Signature('videocore:sync-poll')]
final class SyncPollCommand extends Command
{
    public function handle(VideoSynchronizer $synchronizer): int
    {
        $result = $synchronizer->pollTransitional();

        if ($result->outcome === SyncOutcome::Failed || $result->outcome === SyncOutcome::Partial) {
            $this->error(__('videocore::sync.failure.'.$result->failureKey()));

            return $result->exitCode();
        }

        if ($result->counts->polled > 0) {
            $this->line(__('videocore::sync.console.polled', ['count' => $result->counts->polled]));
        }

        return self::SUCCESS;
    }
}
