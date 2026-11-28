<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * GET /analytics/dimensions/{dimension} (paged).
 */
final readonly class DimensionReport
{
    /**
     * @param  list<DimensionRow>  $rows
     */
    public function __construct(
        public AnalyticsRange $range,
        public ?string $videoId,
        public AnalyticsCoverage $coverage,
        public string $dimension,
        public array $rows,
        public int $totalViews,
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

        return new self(
            range: AnalyticsRange::fromArray($range),
            videoId: Figure::nullableString($data['video_id'] ?? null),
            coverage: AnalyticsCoverage::fromArray($coverage),
            dimension: (string) $data['dimension'],
            rows: array_map(DimensionRow::fromArray(...), $rows),
            totalViews: (int) $data['total_views'],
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
