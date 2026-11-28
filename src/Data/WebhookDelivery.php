<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;

/**
 * One row of an endpoint's delivery log (docs/api/v1-webhook-endpoints.md section 4). `status` and
 * `lastErrorClass` keep the server's raw codes: both are open sets.
 */
final readonly class WebhookDelivery
{
    public function __construct(
        public string $id,
        public string $eventId,
        public string $eventType,
        public string $status,
        public int $attempts,
        public ?int $lastStatusCode,
        public ?string $lastErrorClass,
        public ?int $lastDurationMs,
        public ?CarbonImmutable $lastAttemptAt,
        public ?CarbonImmutable $nextAttemptAt,
        public ?CarbonImmutable $succeededAt,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $updatedAt,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            eventId: (string) $data['event_id'],
            eventType: (string) $data['event_type'],
            status: (string) $data['status'],
            attempts: (int) $data['attempts'],
            lastStatusCode: Parse::nullableInt($data['last_status_code'] ?? null),
            lastErrorClass: Parse::nullableString($data['last_error_class'] ?? null),
            lastDurationMs: Parse::nullableInt($data['last_duration_ms'] ?? null),
            lastAttemptAt: Parse::nullableTimestamp($data['last_attempt_at'] ?? null),
            nextAttemptAt: Parse::nullableTimestamp($data['next_attempt_at'] ?? null),
            succeededAt: Parse::nullableTimestamp($data['succeeded_at'] ?? null),
            createdAt: Parse::timestamp($data['created_at']),
            updatedAt: Parse::timestamp($data['updated_at']),
        );
    }
}
