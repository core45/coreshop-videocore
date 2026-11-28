<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Enums\PathMode;

/**
 * A website (origin) allowed to show one video (contract section 5, EmbedRule).
 */
final readonly class EmbedRule
{
    public function __construct(
        public string $id,
        public string $origin,
        public PathMode $pathMode,
        public ?string $pathRule,
        public CarbonImmutable $createdAt,
    ) {}

    /**
     * The rule in the contract's JSON shape (what the mirror stores).
     *
     * @return array{id: string, origin: string, path_mode: string, path_rule: string|null, created_at: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'origin' => $this->origin,
            'path_mode' => $this->pathMode->value,
            'path_rule' => $this->pathRule,
            'created_at' => $this->createdAt->utc()->format('Y-m-d\\TH:i:s\\Z'),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            origin: (string) $data['origin'],
            pathMode: PathMode::fromApi((string) $data['path_mode']),
            pathRule: Parse::nullableString($data['path_rule'] ?? null),
            createdAt: Parse::timestamp($data['created_at']),
        );
    }
}
