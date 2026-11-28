<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;

/**
 * A webhook endpoint of the account (docs/api/v1-webhook-endpoints.md section 2). The signing secret is
 * never part of it: see WebhookEndpointWithSecret. `disabledReason` keeps the server's raw code, which
 * is an open set (the constants below are the ones known today).
 */
final readonly class WebhookEndpoint
{
    public const string DISABLED_CONSECUTIVE_FAILURES = 'consecutive_failures';

    public const string DISABLED_URL_REFUSED = 'url_refused';

    public const string DISABLED_SECRET_UNREADABLE = 'secret_unreadable';

    /**
     * @param  list<string>  $events
     */
    public function __construct(
        public string $id,
        public string $url,
        public array $events,
        public bool $active,
        public ?CarbonImmutable $disabledAt,
        public ?string $disabledReason,
        public int $consecutiveFailures,
        public string $secretHint,
        public ?CarbonImmutable $secretRotatedAt,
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
            url: (string) $data['url'],
            events: array_values(array_map(strval(...), $data['events'])),
            active: (bool) $data['active'],
            disabledAt: Parse::nullableTimestamp($data['disabled_at'] ?? null),
            disabledReason: Parse::nullableString($data['disabled_reason'] ?? null),
            consecutiveFailures: (int) $data['consecutive_failures'],
            secretHint: (string) $data['secret_hint'],
            secretRotatedAt: Parse::nullableTimestamp($data['secret_rotated_at'] ?? null),
            createdAt: Parse::timestamp($data['created_at']),
            updatedAt: Parse::timestamp($data['updated_at']),
        );
    }
}
