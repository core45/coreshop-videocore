<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

use Carbon\CarbonImmutable;
use Closure;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Data\Tombstone;
use Core45\VideoCore\Data\VideoPage;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCorePagingException;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Mirror\ApplyOutcome;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Support\VideoPager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Keeps the local mirror in step with the VideoCore API (contract section 14, "Sync algorithm").
 *
 * - Incremental: pages `GET /videos?updated_since=<watermark minus overlap>`, applies items and
 *   tombstones through VideoMirror (which ignores anything older than the stored row) and moves the
 *   watermark to the largest server `updated_at` seen. A run that stops on its time budget keeps the
 *   watermark of the pages it applied, so a backlog larger than one budget still advances; a run that
 *   fails half way leaves the watermark alone. Applying a row twice is harmless.
 * - Full: pages everything; a local row the scan did not return is only a candidate, confirmed one by
 *   one with `GET /videos/{id}` (bounded per run, the rest waits for the next run).
 * - The account id of `GET /account` is read at the start of every run; another id than the mirror
 *   holds purges the other account's rows and rebuilds with a full pass.
 * - A failure before any row is written (not configured, key refused, suspended, unreachable) ends
 *   the run with a result and leaves the mirror untouched.
 *
 * One run at a time (a cache lock that outlives the time budget, see lockSeconds()); a run that finds the
 * lock taken is skipped. The scheduled and CLI runs pass `videocore.sync.max_seconds` as their budget.
 */
final readonly class VideoSynchronizer
{
    public const string LOCK = 'videocore:sync';

    /** The contract's overlap (section 14 step 1); a configured value below it is raised to it. */
    public const int MIN_OVERLAP_SECONDS = 300;

    public const int PAGE_SIZE = 100;

    /** The shortest lifetime of the sync lock, in seconds. */
    public const int MIN_LOCK_SECONDS = 1800;

    /**
     * How much longer than the time budget the lock lives: the budget is checked between pages, so the page
     * (up to about 22 s with the retry) or confirmation in flight and the final bookkeeping still run after it.
     */
    public const int LOCK_MARGIN_SECONDS = 300;

    /** `uploading` is deliberately absent: contract section 14 step 2. */
    public const array TRANSITIONAL_STATES = ['validating', 'queued', 'processing'];

    public function __construct(
        private VideoCoreApi $api,
        private SyncStateStore $state,
    ) {}

    /**
     * Lifetime of the sync lock: never shorter than the configured time budget (`videocore.sync.max_seconds`)
     * or the given one plus a margin, so a run within its budget cannot outlive the lock and let a second run
     * start alongside.
     */
    public static function lockSeconds(?int $timeBudgetSeconds = null): int
    {
        return max(self::MIN_LOCK_SECONDS, max(SyncSettings::maxSeconds(), $timeBudgetSeconds ?? 0) + self::LOCK_MARGIN_SECONDS);
    }

    /**
     * Runs an incremental or a full synchronisation. `$timeBudgetSeconds` stops the run early (partial
     * result) once exceeded, checked between pages and between confirmations.
     */
    public function run(SyncMode $mode = SyncMode::Incremental, ?int $timeBudgetSeconds = null): SyncResult
    {
        return $this->guarded($mode->value, true, $timeBudgetSeconds, function (SyncRun $run) use ($mode): ?SyncFailure {
            $watermark = $this->state->snapshot()->watermark;

            if ($mode === SyncMode::Full || ! $watermark instanceof CarbonImmutable || $run->accountChanged) {
                return $this->fullPass($run, $mode === SyncMode::Incremental);
            }

            return $this->incrementalPass($run, $watermark);
        });
    }

    /**
     * Re-reads one video and applies it: a deleted video becomes a tombstone, a `404 video_not_found`
     * drops the row.
     */
    public function syncVideo(string $videoId): SyncResult
    {
        return $this->guarded('video', false, null, function (SyncRun $run) use ($videoId): ?SyncFailure {
            $this->readOne($run, $videoId);

            return null;
        });
    }

    /**
     * Fast polling of rows in a transitional state, at most `videocore.sync.poll_limit` per run, the
     * least recently read first. Does nothing (no request) when no row is transitional.
     */
    public function pollTransitional(): SyncResult
    {
        if (! VideoCoreVideo::query()->whereIn('state', self::TRANSITIONAL_STATES)->whereNull('deleted_at_remote')->exists()) {
            return new SyncResult('poll', SyncOutcome::Completed, new SyncCounts);
        }

        return $this->guarded('poll', false, null, function (SyncRun $run): ?SyncFailure {
            $ids = $run->mirror->query()
                ->whereIn('state', self::TRANSITIONAL_STATES)
                ->whereNull('deleted_at_remote')
                ->oldest('synced_at')
                ->limit(max(1, (int) config('videocore.sync.poll_limit', 50)))
                ->pluck('video_id');

            foreach ($ids as $videoId) {
                $this->readOne($run, (string) $videoId);
                $run->counts->polled++;
            }

            return null;
        });
    }

    private function incrementalPass(SyncRun $run, CarbonImmutable $watermark): ?SyncFailure
    {
        $overlap = max(self::MIN_OVERLAP_SECONDS, (int) config('videocore.sync.overlap_seconds', self::MIN_OVERLAP_SECONDS));
        $highest = $watermark;

        foreach (new VideoPager($this->api)->pages(updatedSince: $watermark->subSeconds($overlap), limit: self::PAGE_SIZE) as $page) {
            $highest = $this->applyPage($run, $page, $highest);
            $run->counts->pages++;

            if ($page->hasMore() && $run->budgetSpent()) {
                $this->keepProgress($highest);

                return SyncFailure::TimeBudget;
            }
        }

        $now = CarbonImmutable::now();
        $this->state->update(['watermark' => $highest, 'last_incremental_at' => $now]);

        return null;
    }

    /**
     * Moves the watermark to the largest `updated_at` of the pages applied so far when a pass stops on
     * its time budget. Listings are ordered by `(updated_at, id)` ascending, so every row not yet seen
     * has an `updated_at` at or after it, and the next run (which starts 300 s earlier) re-reads it.
     * The watermark never moves backwards.
     */
    private function keepProgress(?CarbonImmutable $highest): void
    {
        $previous = $this->state->snapshot()->watermark;

        if ($highest instanceof CarbonImmutable && (! $previous instanceof CarbonImmutable || $highest->gt($previous))) {
            $this->state->update(['watermark' => $highest]);
        }
    }

    private function fullPass(SyncRun $run, bool $alsoIncremental): ?SyncFailure
    {
        $seen = [];
        $highest = null;

        foreach (new VideoPager($this->api)->pages(limit: self::PAGE_SIZE) as $page) {
            $highest = $this->applyPage($run, $page, $highest);

            foreach ($page->items as $item) {
                $seen[$item->id] = true;
            }

            $run->counts->pages++;

            if ($page->hasMore() && $run->budgetSpent()) {
                if ($alsoIncremental) {
                    $this->keepProgress($highest);
                }

                return SyncFailure::TimeBudget;
            }
        }

        $candidates = $run->mirror->query()
            ->whereNull('deleted_at_remote')
            ->oldest('synced_at')
            ->pluck('video_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->reject(fn (string $id): bool => isset($seen[$id]))
            ->values();

        $run->counts->candidates = $candidates->count();
        $limit = max(0, (int) config('videocore.sync.full_confirm_limit', 200));

        foreach ($candidates->take($limit) as $position => $videoId) {
            if ($run->budgetSpent()) {
                $run->counts->deferred = $candidates->count() - $position;

                return SyncFailure::TimeBudget;
            }

            $this->confirmCandidate($run, $videoId);
        }

        $run->counts->deferred = max(0, $candidates->count() - $limit);

        $changes = ['last_full_at' => CarbonImmutable::now()];

        if ($alsoIncremental) {
            $changes['last_incremental_at'] = $changes['last_full_at'];
        }

        $previous = $this->state->snapshot()->watermark;

        if ($highest instanceof CarbonImmutable && (! $previous instanceof CarbonImmutable || $highest->gt($previous))) {
            $changes['watermark'] = $highest;
        }

        $this->state->update($changes);

        return null;
    }

    /**
     * Contract section 14 step 3: deleted on `state: deleted`, cleared on `404 video_not_found`,
     * upserted on any other state. Any other failure stops the run.
     */
    private function confirmCandidate(SyncRun $run, string $videoId): void
    {
        try {
            $video = $this->api->getVideo($videoId);
        } catch (VideoCoreApiException $exception) {
            if ($exception->is(Reason::VideoNotFound)) {
                $run->mirror->forget($videoId);
                $run->counts->cleared++;

                return;
            }

            throw $exception;
        }

        if ($video->state === VideoState::Deleted) {
            $run->mirror->applyTombstone(new Tombstone($video->id, VideoState::Deleted, $video->updatedAt));
            $run->counts->confirmedDeleted++;

            return;
        }

        $run->mirror->applyItem($video);
        $run->counts->upserted++;
    }

    private function readOne(SyncRun $run, string $videoId): void
    {
        try {
            $video = $this->api->getVideo($videoId);
        } catch (VideoCoreApiException $exception) {
            if ($exception->is(Reason::VideoNotFound)) {
                $run->mirror->forget($videoId);
                $run->counts->cleared++;

                return;
            }

            throw $exception;
        }

        $this->tally($run->counts, $run->mirror->applyItem($video));
    }

    private function applyPage(SyncRun $run, VideoPage $page, ?CarbonImmutable $highest): ?CarbonImmutable
    {
        foreach ($page->items as $item) {
            $this->tally($run->counts, $run->mirror->applyItem($item));
            $highest = $this->later($highest, VideoMirror::clampFuture($item->updatedAt));
        }

        foreach ($page->tombstones as $tombstone) {
            $this->tally($run->counts, $run->mirror->applyTombstone($tombstone));
            $run->counts->tombstones++;
            $highest = $this->later($highest, VideoMirror::clampFuture($tombstone->updatedAt));
        }

        return $highest;
    }

    private function later(?CarbonImmutable $current, CarbonImmutable $candidate): CarbonImmutable
    {
        return $current instanceof CarbonImmutable && $current->gte($candidate) ? $current : $candidate;
    }

    private function tally(SyncCounts $counts, ApplyOutcome $outcome): void
    {
        match ($outcome) {
            ApplyOutcome::Created => $counts->created++,
            ApplyOutcome::Updated => $counts->updated++,
            ApplyOutcome::Ignored => $counts->ignored++,
        };
    }

    /**
     * Lock, account check, run the body, translate failures, record the outcome.
     *
     * @param  Closure(SyncRun): ?SyncFailure  $body  Returns null when the pass completed, or the reason it stopped early.
     */
    private function guarded(string $label, bool $full, ?int $timeBudgetSeconds, Closure $body): SyncResult
    {
        $lock = Cache::lock(self::LOCK, self::lockSeconds($timeBudgetSeconds));

        if (! $lock->get()) {
            return SyncResult::skipped($label);
        }

        $counts = new SyncCounts;
        $accountChanged = false;

        try {
            if (! $this->state->available()) {
                return new SyncResult($label, SyncOutcome::Failed, $counts, SyncFailure::StateMissing, 'run the package migrations');
            }

            try {
                $account = $this->api->account();
                $accountChanged = $this->bindAccount($account);

                $deadline = $timeBudgetSeconds === null ? null : microtime(true) + $timeBudgetSeconds;
                $stopped = $body(new SyncRun(VideoMirror::forAccount($account->accountId), $counts, $accountChanged, $deadline));

                $result = $stopped instanceof SyncFailure
                    ? new SyncResult($label, SyncOutcome::Partial, $counts, $stopped, null, null, $accountChanged)
                    : new SyncResult($label, SyncOutcome::Completed, $counts, accountChanged: $accountChanged);
            } catch (VideoCoreException $exception) {
                $result = $this->failed($label, $exception, $counts, $accountChanged);
            }

            $this->record($result, $full);

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Compares the account id with the mirror's. Another account: drop the other account's rows
     * (`VideoMirror::purgeOtherAccounts`), forget the watermark, warn once. Returns whether that happened.
     */
    private function bindAccount(Account $account): bool
    {
        $snapshot = $this->state->snapshot();
        $foreignRows = VideoCoreVideo::query()->where('account_id', '!=', $account->accountId)->exists();
        $changed = $foreignRows || ($snapshot->accountId !== null && $snapshot->accountId !== $account->accountId);

        if ($changed) {
            $purged = VideoMirror::purgeOtherAccounts($account->accountId);
            $this->state->reset($account->accountId);
            Log::warning('VideoCore account changed; the video mirror of the previous account was cleared and will be rebuilt.', [
                'previous_account_id' => $snapshot->accountId,
                'account_id' => $account->accountId,
                'rows_removed' => $purged,
            ]);
        } elseif ($snapshot->accountId === null) {
            $this->state->update(['account_id' => $account->accountId]);
        }

        return $changed;
    }

    private function failed(string $label, VideoCoreException $exception, SyncCounts $counts, bool $accountChanged): SyncResult
    {
        if ($exception instanceof VideoCoreNotConfigured) {
            return new SyncResult($label, SyncOutcome::Failed, $counts, SyncFailure::NotConfigured, implode(', ', $exception->missing), null, $accountChanged);
        }

        if ($exception instanceof VideoCoreUnavailable) {
            return new SyncResult($label, SyncOutcome::Failed, $counts, SyncFailure::Unreachable, $exception->causeClass, null, $accountChanged);
        }

        if ($exception instanceof VideoCorePagingException) {
            return new SyncResult($label, SyncOutcome::Failed, $counts, SyncFailure::Paging, $exception->getMessage(), null, $accountChanged);
        }

        if (! $exception instanceof VideoCoreApiException) {
            return new SyncResult($label, SyncOutcome::Failed, $counts, SyncFailure::ApiError, $exception::class, null, $accountChanged);
        }

        $detail = $exception->reason.', HTTP '.$exception->status.($exception->requestId === null ? '' : ', request '.$exception->requestId);

        $failure = match (true) {
            in_array($exception->reason, [Reason::ApiKeyMissing, Reason::ApiKeyInvalid, Reason::ApiKeyRevoked, Reason::ApiKeyExpired], true), $exception->status === 401 => SyncFailure::KeyRefused,
            in_array($exception->reason, [Reason::AccountSuspended, Reason::ApiKeyOwnerSuspended, Reason::ApiKeyOwnerNotMember], true) => SyncFailure::AccountSuspended,
            $exception->reason === Reason::AbilityMissing => SyncFailure::AbilityMissing,
            $exception->retryAfterSeconds !== null, in_array($exception->reason, [Reason::RateLimited, Reason::RateLimiterUnavailable, Reason::Maintenance], true), in_array($exception->status, [429, 503], true) => SyncFailure::RateLimited,
            default => SyncFailure::ApiError,
        };

        return new SyncResult(
            $label,
            $failure === SyncFailure::RateLimited ? SyncOutcome::Partial : SyncOutcome::Failed,
            $counts,
            $failure,
            $detail,
            $exception->retryAfterSeconds,
            $accountChanged,
        );
    }

    /**
     * Writes the outcome of a run. Polls and single-video reads only record a failure, so their
     * constant traffic never overwrites the figures of the last real sync.
     */
    private function record(SyncResult $result, bool $full): void
    {
        $now = CarbonImmutable::now();
        $changes = [];

        if ($full) {
            $changes = [
                'last_run_at' => $now,
                'counts' => $result->counts->toArray() + ['kind' => $result->label, 'outcome' => $result->outcome->value],
            ];

            if ($result->isCompleted()) {
                $changes += ['last_success_at' => $now, 'last_error' => null, 'last_error_at' => null];
            }
        }

        if ($result->failure instanceof SyncFailure) {
            $changes += ['last_error' => $result->errorText(), 'last_error_at' => $now];
        }

        if ($changes !== []) {
            $this->state->update($changes);
        }
    }
}
