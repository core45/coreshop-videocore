<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * GET /analytics/videos (paged).
 */
final readonly class VideosReport
{
    /**
     * @param  list<VideoMetricsRow>  $rows
     */
    public function __construct(
        public AnalyticsRange $range,
        public ?string $videoId,
        public AnalyticsCoverage $coverage,
        public array $rows,
        public AnalyticsMetrics $total,
        public int $page,
        public int $perPage,
        public int $totalRows,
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
        /** @var list<array<string, mixed>> $rows */
        $rows = $data['data'];
        /** @var array{impressions: int, views: int, captured_views: int, unique_viewers: int|null, watched_seconds: int, finishes: int, average_watched_seconds: int|null, average_percent_watched: float|int|null, completion_rate: float|int|null, play_rate: float|int|null} $total */
        $total = $data['total'];

        return new self(
            range: AnalyticsRange::fromArray($range),
            videoId: Figure::nullableString($data['video_id'] ?? null),
            coverage: AnalyticsCoverage::fromArray($coverage),
            rows: array_map(VideoMetricsRow::fromArray(...), $rows),
            total: AnalyticsMetrics::fromArray($total),
            page: (int) $data['page'],
            perPage: (int) $data['per_page'],
            totalRows: (int) $data['total_rows'],
        );
    }

    public function lastPage(): int
    {
        return Figure::lastPage($this->totalRows, $this->perPage);
    }
}
