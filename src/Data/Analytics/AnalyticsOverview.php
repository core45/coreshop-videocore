<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * GET /analytics/overview.
 */
final readonly class AnalyticsOverview
{
    /**
     * @param  list<DatedMetrics>  $daily
     */
    public function __construct(
        public AnalyticsRange $range,
        public ?string $videoId,
        public AnalyticsCoverage $coverage,
        public AnalyticsMetrics $current,
        public PreviousPeriod $previous,
        public array $daily,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        /** @var array{preset: string, from: string, to: string, days: int, adjusted: bool} $range */
        $range = $data['range'];
        /** @var array{capture_started_on: string|null, starts_before_capture: bool, unique_viewers_from: string|null, unique_viewers_partial: bool, updated_at: string|null} $coverage */
        $coverage = $data['coverage'];
        /** @var array{impressions: int, views: int, captured_views: int, unique_viewers: int|null, watched_seconds: int, finishes: int, average_watched_seconds: int|null, average_percent_watched: float|int|null, completion_rate: float|int|null, play_rate: float|int|null} $current */
        $current = $data['current'];
        /** @var array{from: string, to: string, metrics: array<string, mixed>, views_comparable: bool, unique_viewers_comparable: bool} $previous */
        $previous = $data['previous'];
        /** @var list<array<string, mixed>> $daily */
        $daily = $data['daily'];

        return new self(
            range: AnalyticsRange::fromArray($range),
            videoId: Figure::nullableString($data['video_id'] ?? null),
            coverage: AnalyticsCoverage::fromArray($coverage),
            current: AnalyticsMetrics::fromArray($current),
            previous: PreviousPeriod::fromArray($previous),
            daily: array_map(DatedMetrics::fromArray(...), $daily),
        );
    }
}
