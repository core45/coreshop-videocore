<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * Engagement figures of one video or of the total row (contract: GET /analytics/engagement).
 */
final readonly class EngagementFigures
{
    public function __construct(
        public int $capturedViews,
        public ?float $averagePercentWatched,
        public ?float $completionRate,
        public int $reached25,
        public int $reached50,
        public int $reached75,
        public int $reached100,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            capturedViews: (int) $data['captured_views'],
            averagePercentWatched: Figure::nullableFloat($data['average_percent_watched'] ?? null),
            completionRate: Figure::nullableFloat($data['completion_rate'] ?? null),
            reached25: (int) $data['reached_25'],
            reached50: (int) $data['reached_50'],
            reached75: (int) $data['reached_75'],
            reached100: (int) $data['reached_100'],
        );
    }
}
