<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * GET /analytics/retention.
 */
final readonly class RetentionReport
{
    /**
     * @param  list<RetentionCurve>  $curves
     */
    public function __construct(
        public AnalyticsRange $range,
        public ?string $videoId,
        public AnalyticsCoverage $coverage,
        public array $curves,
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
        /** @var list<array<string, mixed>> $curves */
        $curves = $data['curves'];

        return new self(
            range: AnalyticsRange::fromArray($range),
            videoId: Figure::nullableString($data['video_id'] ?? null),
            coverage: AnalyticsCoverage::fromArray($coverage),
            curves: array_map(RetentionCurve::fromArray(...), $curves),
        );
    }
}
