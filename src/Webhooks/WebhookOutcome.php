<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

/**
 * What the receiver did with one accepted webhook event (column `videocore_webhook_events.outcome`).
 */
enum WebhookOutcome: string
{
    /** Accepted; the video refresh has not finished yet. */
    case Pending = 'pending';

    /** The video was re-read from the API and applied to the mirror. */
    case Refreshed = 'refreshed';

    /** The API reported the video deleted; the mirror row is a tombstone. */
    case Tombstoned = 'tombstoned';

    /** The API answered `404 video_not_found`; the mirror row was removed. */
    case Forgotten = 'forgotten';

    /** An account event (quota) was recorded and the cached account dropped. */
    case Recorded = 'recorded';

    /** A `webhook.test` event. */
    case Test = 'test';

    /** Another or an unknown account, an unknown event type or API version, or no usable video id. */
    case Ignored = 'ignored';

    /** The API refresh failed (an API error, or VideoCore unreachable); the scheduled sync applies the change instead. */
    case Deferred = 'deferred';

    /**
     * The refresh crashed with an unexpected error (a bug, the database, a worker timeout) after the 2xx
     * was sent. It was reported; the scheduled sync applies the change instead.
     */
    case Failed = 'failed';
}
