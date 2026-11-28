<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Tombstone;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Mirror\VideoMirror;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Re-reads one video after a video webhook and applies the API's answer to the mirror, exactly as the
 * sync confirms a candidate (`VideoSynchronizer::confirmCandidate`): `state: deleted` becomes a
 * tombstone, `404 video_not_found` removes the row, any other state is applied as an item. The
 * webhook payload never reaches the mirror; only its video id is used.
 *
 * One `GET /videos/{id}` and nothing else: the account was already checked against the remembered
 * one (no `GET /account`), and the sync lock is not taken (the mirror's timestamp rule makes a
 * concurrent sync harmless). The request timeout is lowered to `videocore.webhooks.api_timeout` for
 * this call only. An API failure is recorded as `deferred`, any other error (reported) as `failed`,
 * and a worker that gives up on the job (timeout) as `failed` too: never retried here, never left
 * `pending`, because the sender already got its 2xx and will not redeliver. The scheduled sync applies
 * the change.
 *
 * Idempotent: before any API call one conditional UPDATE checks that the row is still `pending` under
 * the claim this job was queued for. A job that waited in the queue while a redelivery took the event
 * over, or that runs a second time, does nothing more than that query.
 */
#[Timeout(30)]
#[Tries(1)]
final class RefreshVideoFromWebhook implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $eventId,
        public readonly string $accountId,
        public readonly string $videoId,
        public readonly ?string $claimToken = null,
    ) {}

    public function handle(VideoCoreApi $api, WebhookEventStore $store, Repository $config): void
    {
        if (! $store->startRefresh($this->eventId, $this->claimToken)) {
            return;
        }

        try {
            $outcome = $this->refresh($api, $config);
        } catch (Throwable $exception) {
            report($exception);
            Log::error('VideoCore webhook: the video refresh crashed; the scheduled sync will apply it.', [
                'event_id' => $this->eventId,
                'video_id' => $this->videoId,
                'error' => $exception::class,
            ]);
            $outcome = WebhookOutcome::Failed;
        }

        $store->finish($this->eventId, $outcome);
    }

    /**
     * Called by the queue when it gives up on the job (for example a worker timeout), so the row does
     * not stay `pending` for good.
     */
    public function failed(?Throwable $exception): void
    {
        resolve(WebhookEventStore::class)->failIfPending($this->eventId);
        Log::error('VideoCore webhook: the video refresh job failed; the scheduled sync will apply it.', [
            'event_id' => $this->eventId,
            'video_id' => $this->videoId,
            'error' => $exception instanceof Throwable ? $exception::class : null,
        ]);
    }

    private function refresh(VideoCoreApi $api, Repository $config): WebhookOutcome
    {
        $mirror = VideoMirror::forAccount($this->accountId);
        $timeout = $config->get('videocore.timeout');
        $connectTimeout = $config->get('videocore.connect_timeout');
        $limit = WebhookSettings::apiTimeoutSeconds();

        $config->set('videocore.timeout', min(max(1, (int) ($timeout ?? 10)), $limit));
        $config->set('videocore.connect_timeout', min(max(1, (int) ($connectTimeout ?? 3)), $limit));

        try {
            $video = $api->getVideo($this->videoId);
        } catch (VideoCoreApiException $exception) {
            if ($exception->is(Reason::VideoNotFound)) {
                $mirror->forget($this->videoId);

                return WebhookOutcome::Forgotten;
            }

            return $this->deferred($exception);
        } catch (VideoCoreException $exception) {
            return $this->deferred($exception);
        } finally {
            $config->set('videocore.timeout', $timeout);
            $config->set('videocore.connect_timeout', $connectTimeout);
        }

        if ($video->state === VideoState::Deleted) {
            $mirror->applyTombstone(new Tombstone($video->id, VideoState::Deleted, $video->updatedAt));

            return WebhookOutcome::Tombstoned;
        }

        $mirror->applyItem($video);

        return WebhookOutcome::Refreshed;
    }

    private function deferred(VideoCoreException $exception): WebhookOutcome
    {
        Log::warning('VideoCore webhook: the video could not be refreshed; the scheduled sync will apply it.', [
            'event_id' => $this->eventId,
            'video_id' => $this->videoId,
            'error' => $exception::class,
            'reason' => $exception instanceof VideoCoreApiException ? $exception->reason : null,
        ]);

        return WebhookOutcome::Deferred;
    }
}
