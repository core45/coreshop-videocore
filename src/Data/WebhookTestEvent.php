<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;

/**
 * The answer of queueing a test event (docs/api/v1-webhook-endpoints.md, `POST .../test`). `eventId`
 * is the `id` of the envelope the receiver will get.
 */
final readonly class WebhookTestEvent
{
    public function __construct(
        public string $eventId,
        public string $eventType,
        public CarbonImmutable $createdAt,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['event_id'],
            (string) $data['event_type'],
            Parse::timestamp($data['created_at']),
        );
    }
}
