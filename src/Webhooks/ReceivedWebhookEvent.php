<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Models\Casts\UtcTimestamp;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * One accepted webhook event (table `videocore_webhook_events`). Written only through
 * {@see WebhookEventStore}. Timestamps are UTC wall-clock time.
 *
 * @property int $id
 * @property string $event_id
 * @property string $event_type
 * @property string|null $account_id
 * @property string|null $video_id
 * @property string|null $details
 * @property WebhookOutcome $outcome
 * @property CarbonImmutable $received_at time of first receipt, never moved by a reclaim
 * @property CarbonImmutable|null $claimed_at when the current claim was taken or its refresh started
 * @property string|null $claim_token
 * @property CarbonImmutable|null $processed_at
 */
#[Table(name: 'videocore_webhook_events')]
#[WithoutTimestamps]
final class ReceivedWebhookEvent extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'outcome' => WebhookOutcome::class,
            'received_at' => UtcTimestamp::class,
            'claimed_at' => UtcTimestamp::class,
            'processed_at' => UtcTimestamp::class,
        ];
    }

    /**
     * The validated quota fields of an account event.
     *
     * @return array<string, int|string>
     */
    public function detailsArray(): array
    {
        $decoded = is_string($this->details) ? json_decode($this->details, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
