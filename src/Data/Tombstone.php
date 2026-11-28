<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Enums\VideoState;

/**
 * A deleted video in a `GET /videos?updated_since=` listing: exactly id, state and updated_at
 * (contract section 5, Tombstone).
 */
final readonly class Tombstone
{
    public function __construct(
        public string $id,
        public VideoState $state,
        public CarbonImmutable $updatedAt,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            state: VideoState::fromApi((string) $data['state']),
            updatedAt: Parse::timestamp($data['updated_at']),
        );
    }
}
