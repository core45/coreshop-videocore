<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The record of accepted webhook events (table `videocore_webhook_events`), the replay and duplicate
 * guard. {@see self::claim()} inserts with `insertOrIgnore` on the unique event id, so two
 * concurrent deliveries of one event (VideoCore delivers at least once and its sweep can re-send an
 * attempt) are told apart by the database, never by a read followed by a write.
 */
final class WebhookEventStore
{
    public const string TABLE = 'videocore_webhook_events';

    /** The prune never deletes a `pending` row younger than this. */
    public const int PENDING_KEEP_SECONDS = 86400;

    /**
     * Records the event as received and claims it. Returns the claim token the first time this event id
     * is seen, null for a repeat. `received_at` is the time of first receipt and is never moved.
     *
     * @param  array<string, int|string>  $details
     */
    public function claim(WebhookEnvelope $envelope, ?string $videoId, array $details = []): ?string
    {
        $token = $this->newToken();
        $now = $this->utcNow();

        $inserted = DB::table(self::TABLE)->insertOrIgnore([
            'event_id' => $envelope->id,
            'event_type' => $envelope->type,
            'account_id' => $envelope->accountId,
            'video_id' => $videoId,
            'details' => $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'outcome' => WebhookOutcome::Pending->value,
            'received_at' => $now,
            'claimed_at' => $now,
            'claim_token' => $token,
            'processed_at' => null,
        ]) === 1;

        return $inserted ? $token : null;
    }

    /**
     * Takes over an event whose row is still `pending` although it was claimed (or its refresh started)
     * more than {@see WebhookSettings::stuckAfterSeconds()} ago: the work behind it crashed or was lost.
     * One conditional UPDATE writes a new `claimed_at` and claim token, so exactly one of several
     * concurrent redeliveries gets the token; a finished row never matches. A row written before
     * `claimed_at` existed is judged by `received_at`. Returns the new token, or null.
     */
    public function reclaimStuck(string $eventId): ?string
    {
        $cutoff = CarbonImmutable::now('UTC')->subSeconds(WebhookSettings::stuckAfterSeconds())->format('Y-m-d H:i:s');
        $token = $this->newToken();

        $updated = DB::table(self::TABLE)
            ->where('event_id', $eventId)
            ->where('outcome', WebhookOutcome::Pending->value)
            ->where(static function (Builder $query) use ($cutoff): void {
                $query->where('claimed_at', '<', $cutoff)
                    ->orWhere(static function (Builder $legacy) use ($cutoff): void {
                        $legacy->whereNull('claimed_at')->where('received_at', '<', $cutoff);
                    });
            })
            ->update(['claimed_at' => $this->utcNow(), 'claim_token' => $token]) === 1;

        return $updated ? $token : null;
    }

    /**
     * Undoes a claim whose synchronous handling failed (the sender gets a 5xx and retries), so the retry
     * claims the event at once instead of waiting for the reclaim threshold. Only the still-pending row
     * of this very claim is deleted.
     */
    public function release(string $eventId, string $token): void
    {
        DB::table(self::TABLE)
            ->where('event_id', $eventId)
            ->where('outcome', WebhookOutcome::Pending->value)
            ->where('claim_token', $token)
            ->delete();
    }

    /**
     * Called by the refresh before any API call: true when the row is still `pending` under this claim
     * (one conditional UPDATE, which clears the token and restarts `claimed_at`), false when the event
     * was finished or taken over by a later claim meanwhile, so a duplicate job costs one query. A job
     * without a token (queued before tokens existed) only needs the row to be pending.
     */
    public function startRefresh(string $eventId, ?string $token): bool
    {
        $query = DB::table(self::TABLE)
            ->where('event_id', $eventId)
            ->where('outcome', WebhookOutcome::Pending->value);

        if ($token !== null) {
            $query->where('claim_token', $token);
        }

        return $query->update(['claim_token' => null, 'claimed_at' => $this->utcNow()]) === 1;
    }

    /**
     * When the newest event that proves the endpoint works was first received: a finished one that was
     * not ignored (another account or unknown type) and whose refresh did not fail. With
     * `$videoEventsOnly` only events about a video count. Null when there is none.
     */
    public function lastAcceptedAt(bool $videoEventsOnly = false): ?CarbonImmutable
    {
        $query = ReceivedWebhookEvent::query()->whereNotIn('outcome', [
            WebhookOutcome::Pending->value,
            WebhookOutcome::Ignored->value,
            WebhookOutcome::Deferred->value,
            WebhookOutcome::Failed->value,
        ]);

        if ($videoEventsOnly) {
            $query->whereNotNull('video_id');
        }

        return $query->latest('received_at')->first()?->received_at;
    }

    /**
     * When the newest video refresh that did not work (`deferred` or `failed`) finished. Null when none.
     */
    public function lastFailedRefreshAt(): ?CarbonImmutable
    {
        return ReceivedWebhookEvent::query()
            ->whereIn('outcome', [WebhookOutcome::Deferred->value, WebhookOutcome::Failed->value])
            ->whereNotNull('video_id')
            ->whereNotNull('processed_at')
            ->latest('processed_at')
            ->first()?->processed_at;
    }

    public function finish(string $eventId, WebhookOutcome $outcome): void
    {
        DB::table(self::TABLE)->where('event_id', $eventId)->update([
            'outcome' => $outcome->value,
            'processed_at' => $this->utcNow(),
        ]);
    }

    /**
     * Records `failed` for an event whose refresh was given up on (a worker timeout), unless the row
     * was finished meanwhile.
     */
    public function failIfPending(string $eventId): void
    {
        DB::table(self::TABLE)
            ->where('event_id', $eventId)
            ->where('outcome', WebhookOutcome::Pending->value)
            ->update(['outcome' => WebhookOutcome::Failed->value, 'processed_at' => $this->utcNow()]);
    }

    public function find(string $eventId): ?ReceivedWebhookEvent
    {
        return ReceivedWebhookEvent::query()->where('event_id', $eventId)->first();
    }

    /**
     * The newest recorded account event (`quota.*`) of the given account, for the admin. Null when
     * none was received, or the account is unknown.
     */
    public function latestAccountEvent(?string $accountId): ?ReceivedWebhookEvent
    {
        if ($accountId === null) {
            return null;
        }

        return ReceivedWebhookEvent::query()
            ->where('account_id', $accountId)
            ->where('event_type', 'like', 'quota.%')
            ->where('outcome', WebhookOutcome::Recorded->value)
            ->latest('received_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Deletes rows received more than `$days` days ago, but never a `pending` row younger than a day. Returns the number removed.
     */
    public function prune(int $days = WebhookSettings::RETENTION_DAYS): int
    {
        return DB::table(self::TABLE)
            ->where('received_at', '<', CarbonImmutable::now('UTC')->subDays(max(1, $days))->format('Y-m-d H:i:s'))
            ->where(static function (Builder $query): void {
                $query->where('outcome', '!=', WebhookOutcome::Pending->value)
                    ->orWhere('received_at', '<', CarbonImmutable::now('UTC')->subSeconds(self::PENDING_KEEP_SECONDS)->format('Y-m-d H:i:s'));
            })
            ->delete();
    }

    private function utcNow(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
    }

    private function newToken(): string
    {
        return (string) Str::ulid();
    }
}
