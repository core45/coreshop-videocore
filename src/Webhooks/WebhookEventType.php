<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

/**
 * The event types VideoCore sends (VideoCore `app/Api/Webhooks/WebhookEventType.php`). Any other
 * `type` is acknowledged and recorded as ignored.
 */
enum WebhookEventType: string
{
    case VideoReady = 'video.ready';
    case VideoFailed = 'video.failed';
    case VideoArchived = 'video.archived';
    case VideoDeleted = 'video.deleted';
    case QuotaThresholdReached = 'quota.threshold_reached';
    case QuotaCapacityRestored = 'quota.capacity_restored';
    case WebhookTest = 'webhook.test';

    public function isVideoEvent(): bool
    {
        return str_starts_with($this->value, 'video.');
    }

    public function isAccountEvent(): bool
    {
        return str_starts_with($this->value, 'quota.');
    }
}
