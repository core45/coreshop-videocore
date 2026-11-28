<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * The "Metrics" object of contract section 10. Ratios and the unique viewer count can be null
 * (nothing to compute from, or outside the retained window); null is never shown as 0.
 */
final readonly class AnalyticsMetrics
{
    public function __construct(
        public int $impressions,
        public int $views,
        public int $capturedViews,
        public ?int $uniqueViewers,
        public int $watchedSeconds,
        public int $finishes,
        public ?int $averageWatchedSeconds,
        public ?float $averagePercentWatched,
        public ?float $completionRate,
        public ?float $playRate,
    ) {}

    /**
     * @param  array{impressions: int, views: int, captured_views: int, unique_viewers: int|null, watched_seconds: int, finishes: int, average_watched_seconds: int|null, average_percent_watched: float|int|null, completion_rate: float|int|null, play_rate: float|int|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            impressions: (int) $data['impressions'],
            views: (int) $data['views'],
            capturedViews: (int) $data['captured_views'],
            uniqueViewers: Figure::nullableInt($data['unique_viewers'] ?? null),
            watchedSeconds: (int) $data['watched_seconds'],
            finishes: (int) $data['finishes'],
            averageWatchedSeconds: Figure::nullableInt($data['average_watched_seconds'] ?? null),
            averagePercentWatched: Figure::nullableFloat($data['average_percent_watched'] ?? null),
            completionRate: Figure::nullableFloat($data['completion_rate'] ?? null),
            playRate: Figure::nullableFloat($data['play_rate'] ?? null),
        );
    }
}
