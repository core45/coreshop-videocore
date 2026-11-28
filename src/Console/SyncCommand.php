<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console;

use Core45\VideoCore\Sync\SyncMode;
use Core45\VideoCore\Sync\SyncOutcome;
use Core45\VideoCore\Sync\SyncResult;
use Core45\VideoCore\Sync\SyncSettings;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * `videocore:sync`: incremental sync of the video mirror; `--full` for the full reconciliation,
 * `--video=<id>` to re-read one video. Exit code 0 completed (or another run holds the lock), 1 could
 * not run, 2 stopped early and resumes next time (also when the run used up `videocore.sync.max_seconds`;
 * the progress of the pages it applied is kept).
 */
#[Description('Synchronise the local VideoCore video mirror')]
#[Signature('videocore:sync
        {--full : Page every video and confirm local rows the scan did not return}
        {--video= : Re-read this one VideoCore video id}')]
final class SyncCommand extends Command
{
    public function handle(VideoSynchronizer $synchronizer): int
    {
        $video = $this->option('video');

        if ($video !== null && (bool) $this->option('full')) {
            $this->error(__('videocore::sync.console.video_and_full'));

            return self::INVALID;
        }

        $result = is_string($video) && $video !== ''
            ? $synchronizer->syncVideo($video)
            : $synchronizer->run((bool) $this->option('full') ? SyncMode::Full : SyncMode::Incremental, SyncSettings::maxSeconds());

        $this->report($result);

        return $result->exitCode();
    }

    private function report(SyncResult $result): void
    {
        $counts = $result->counts;

        if ($result->accountChanged) {
            $this->warn(__('videocore::sync.console.account_changed'));
        }

        match ($result->outcome) {
            SyncOutcome::Skipped => $this->line(__('videocore::sync.console.skipped')),
            SyncOutcome::Completed => $this->info(__('videocore::sync.console.completed', ['kind' => $result->label])),
            SyncOutcome::Partial => $this->warn(__('videocore::sync.console.partial', ['reason' => __('videocore::sync.failure.'.$result->failureKey('rate_limited'))])),
            SyncOutcome::Failed => $this->error(__('videocore::sync.failure.'.$result->failureKey())),
        };

        if ($result->outcome === SyncOutcome::Failed && $result->detail !== null && $result->detail !== '') {
            $this->line('  '.OutputFormatter::escape($result->detail));
        }

        if ($result->retryAfterSeconds !== null) {
            $this->line(__('videocore::sync.console.retry_after', ['seconds' => $result->retryAfterSeconds]));
        }

        if ($result->outcome !== SyncOutcome::Skipped) {
            $this->line(__('videocore::sync.console.counts', [
                'pages' => $counts->pages,
                'created' => $counts->created,
                'updated' => $counts->updated,
                'ignored' => $counts->ignored,
                'tombstones' => $counts->tombstones,
            ]));
        }

        if ($counts->candidates > 0) {
            $this->line(__('videocore::sync.console.reconciliation', [
                'candidates' => $counts->candidates,
                'deleted' => $counts->confirmedDeleted,
                'cleared' => $counts->cleared,
                'upserted' => $counts->upserted,
                'deferred' => $counts->deferred,
            ]));
        }
    }
}
