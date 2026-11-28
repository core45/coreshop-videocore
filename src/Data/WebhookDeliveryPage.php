<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

/**
 * One page of an endpoint's delivery log, newest first. Pass `nextCursor` back unchanged to read the
 * next page; null means this was the last one. Never decode a cursor.
 */
final readonly class WebhookDeliveryPage
{
    /**
     * @param  list<WebhookDelivery>  $deliveries
     */
    public function __construct(
        public array $deliveries,
        public ?string $nextCursor,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            array_values(array_map(WebhookDelivery::fromArray(...), $data['data'])),
            Parse::nullableString($data['next_cursor'] ?? null),
        );
    }
}
