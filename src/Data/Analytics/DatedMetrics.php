<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * Metrics of one day (overview `daily` item, key `date`) or of one bucket (dates row, keys
 * `period`, `first_day`, `last_day`). For a day, period, firstDay and lastDay are all that date.
 */
final readonly class DatedMetrics
{
    public function __construct(
        public string $period,
        public string $firstDay,
        public string $lastDay,
        public AnalyticsMetrics $metrics,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $period = (string) ($data['period'] ?? $data['date']);

        /** @var array{impressions: int, views: int, captured_views: int, unique_viewers: int|null, watched_seconds: int, finishes: int, average_watched_seconds: int|null, average_percent_watched: float|int|null, completion_rate: float|int|null, play_rate: float|int|null} $metrics */
        $metrics = $data['metrics'];

        return new self(
            period: $period,
            firstDay: (string) ($data['first_day'] ?? $period),
            lastDay: (string) ($data['last_day'] ?? $period),
            metrics: AnalyticsMetrics::fromArray($metrics),
        );
    }
}
