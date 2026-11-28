<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * One row of GET /analytics/videos. The title may be null.
 */
final readonly class VideoMetricsRow
{
    public function __construct(
        public string $videoId,
        public ?string $title,
        public ?string $uploadedOn,
        public AnalyticsMetrics $metrics,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        /** @var array{impressions: int, views: int, captured_views: int, unique_viewers: int|null, watched_seconds: int, finishes: int, average_watched_seconds: int|null, average_percent_watched: float|int|null, completion_rate: float|int|null, play_rate: float|int|null} $metrics */
        $metrics = $data['metrics'];

        return new self(
            videoId: (string) $data['video_id'],
            title: Figure::nullableString($data['title'] ?? null),
            uploadedOn: Figure::nullableString($data['uploaded_on'] ?? null),
            metrics: AnalyticsMetrics::fromArray($metrics),
        );
    }
}
