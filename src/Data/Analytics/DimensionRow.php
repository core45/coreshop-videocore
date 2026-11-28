<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * One row of GET /analytics/dimensions/{dimension}. `onApprovedList` is set for sources only.
 */
final readonly class DimensionRow
{
    public function __construct(
        public string $key,
        public string $label,
        public int $views,
        public ?float $share,
        public int $watchedSeconds,
        public ?float $averagePercentWatched,
        public ?bool $onApprovedList,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: (string) $data['key'],
            label: (string) $data['label'],
            views: (int) $data['views'],
            share: Figure::nullableFloat($data['share'] ?? null),
            watchedSeconds: (int) $data['watched_seconds'],
            averagePercentWatched: Figure::nullableFloat($data['average_percent_watched'] ?? null),
            onApprovedList: Figure::nullableBool($data['on_approved_list'] ?? null),
        );
    }
}
