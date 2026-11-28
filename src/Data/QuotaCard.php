<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

/**
 * Storage or transfer figures of the current billing period (contract section 6). All sizes are
 * integer bytes. `usedSourceBytes` and `usedGeneratedBytes` exist on the storage card only and are
 * null on the transfer card.
 */
final readonly class QuotaCard
{
    public function __construct(
        public int $usedBytes,
        public int $limitBytes,
        public int $purchasedBytes,
        public int $remainingBytes,
        public int $percentUsed,
        public ?int $usedSourceBytes = null,
        public ?int $usedGeneratedBytes = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            usedBytes: (int) $data['used_bytes'],
            limitBytes: (int) $data['limit_bytes'],
            purchasedBytes: (int) $data['purchased_bytes'],
            remainingBytes: (int) $data['remaining_bytes'],
            percentUsed: (int) $data['percent_used'],
            usedSourceBytes: Parse::nullableInt($data['used_source_bytes'] ?? null),
            usedGeneratedBytes: Parse::nullableInt($data['used_generated_bytes'] ?? null),
        );
    }
}
