<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Handles one verified, well-formed webhook event. The payload is a hint, never the truth:
 *
 * 1. the event id (from the signed body) is claimed in the store; a repeat does nothing, unless its row
 *    is still `pending` after {@see WebhookSettings::stuckAfterSeconds()} (the work behind it was lost):
 *    then exactly one redelivery takes it over. When anything below throws, the claim is released
 *    before the exception becomes a 5xx, so the sender's retry processes the event at once;
 * 2. the payload's `account_id` must equal the shop's remembered account
 *    ({@see CurrentAccount::lastKnown()}, no API call); unknown or different: `ignored`;
 * 3. a video event queues {@see RefreshVideoFromWebhook} (on a `sync` queue it runs as a deferred
 *    callback after the response is sent, so the sender gets its 2xx at once), which re-reads the
 *    video from the API;
 * 4. an account event (`quota.*`) is recorded with its validated fields and the cached account is
 *    dropped, so the next page shows fresh usage from `GET /account`;
 * 5. `webhook.test` is recorded as `test`; any other type or API version as `ignored`.
 *
 * Every accepted event is answered 2xx by the caller: the sender disables an endpoint after 15
 * failed attempts in a row and never replays what it missed, so an event that was accepted or
 * deliberately ignored must never count as a failure.
 */
final readonly class WebhookReceiver
{
    public function __construct(
        private WebhookEventStore $store,
        private VideoCoreApi $api,
    ) {}

    public function receive(WebhookEnvelope $envelope): WebhookOutcome
    {
        $type = WebhookEventType::tryFrom($envelope->type);
        $videoId = $type?->isVideoEvent() === true ? $envelope->videoId() : null;
        $details = $type?->isAccountEvent() === true ? $envelope->quotaDetails() : [];

        $token = $this->store->claim($envelope, $videoId, $details) ?? $this->store->reclaimStuck($envelope->id);

        if ($token === null) {
            return WebhookOutcome::Pending;
        }

        try {
            $outcome = $this->handle($envelope, $type, $videoId, $token);
        } catch (Throwable $exception) {
            $this->release($envelope->id, $token);

            throw $exception;
        }

        Log::info('VideoCore webhook received.', [
            'event_id' => $envelope->id,
            'event_type' => $envelope->type,
            'outcome' => $outcome->value,
        ]);

        return $outcome;
    }

    /**
     * Releases a claim after a synchronous failure. A failure to release (the database being the cause)
     * is reported and swallowed, so the original exception still reaches the caller; the time-based
     * reclaim then takes over.
     */
    private function release(string $eventId, string $token): void
    {
        try {
            $this->store->release($eventId, $token);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function handle(WebhookEnvelope $envelope, ?WebhookEventType $type, ?string $videoId, string $token): WebhookOutcome
    {
        $accountId = CurrentAccount::lastKnown();

        if (! $type instanceof WebhookEventType || $envelope->apiVersion !== WebhookEnvelope::API_VERSION || $accountId === null || $envelope->accountId !== $accountId) {
            return $this->finish($envelope, WebhookOutcome::Ignored);
        }

        if ($type === WebhookEventType::WebhookTest) {
            return $this->finish($envelope, WebhookOutcome::Test);
        }

        if ($type->isAccountEvent()) {
            $this->api->forgetCache();

            return $this->finish($envelope, WebhookOutcome::Recorded);
        }

        if ($videoId === null) {
            return $this->finish($envelope, WebhookOutcome::Ignored);
        }

        $job = new RefreshVideoFromWebhook($envelope->id, $accountId, $videoId, $token);

        if (in_array(config('queue.default'), ['sync', 'null', null], true)) {
            defer(static fn () => dispatch_sync($job));
        } else {
            dispatch($job);
        }

        return WebhookOutcome::Pending;
    }

    private function finish(WebhookEnvelope $envelope, WebhookOutcome $outcome): WebhookOutcome
    {
        $this->store->finish($envelope->id, $outcome);

        return $outcome;
    }
}
