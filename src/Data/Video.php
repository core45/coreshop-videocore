<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Enums\VideoState;

/**
 * A video as the API returns it (contract section 5, Video).
 *
 * `embedRules` is always a list, possibly empty, in list items and detail answers alike (contract
 * section 5): a body without the field does not match the contract and fails to map. `stateCode` keeps the server's raw state string: `state` is
 * VideoState::Unknown for a code this client does not know, and Unknown is never playable.
 */
final readonly class Video
{
    /**
     * @param  list<EmbedRule>  $embedRules
     */
    public function __construct(
        public string $id,
        public ?string $title,
        public ?string $description,
        public VideoState $state,
        public string $stateCode,
        public ?string $failureReason,
        public ?float $durationSeconds,
        public ?int $width,
        public ?int $height,
        public ?int $sourceBytes,
        public bool $hasPoster,
        public EmbedOptions $embed,
        public array $embedRules,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $updatedAt,
        public ?CarbonImmutable $lastProcessedAt,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $stateCode = (string) $data['state'];

        return new self(
            id: (string) $data['id'],
            title: Parse::nullableString($data['title'] ?? null),
            description: Parse::nullableString($data['description'] ?? null),
            state: VideoState::fromApi($stateCode),
            stateCode: $stateCode,
            failureReason: Parse::nullableString($data['failure_reason'] ?? null),
            durationSeconds: isset($data['duration_seconds']) ? (float) $data['duration_seconds'] : null,
            width: Parse::nullableInt($data['width'] ?? null),
            height: Parse::nullableInt($data['height'] ?? null),
            sourceBytes: Parse::nullableInt($data['source_bytes'] ?? null),
            hasPoster: (bool) $data['has_poster'],
            embed: EmbedOptions::fromArray($data['embed']),
            embedRules: array_values(array_map(EmbedRule::fromArray(...), $data['embed_rules'])),
            createdAt: Parse::timestamp($data['created_at']),
            updatedAt: Parse::timestamp($data['updated_at']),
            lastProcessedAt: Parse::nullableTimestamp($data['last_processed_at'] ?? null),
        );
    }
}
