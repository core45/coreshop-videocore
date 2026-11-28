<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Data\Parse;

/**
 * Which days the figures are complete for (contract section 10, "Common response fields").
 */
final readonly class AnalyticsCoverage
{
    public function __construct(
        public ?string $captureStartedOn,
        public bool $startsBeforeCapture,
        public ?string $uniqueViewersFrom,
        public bool $uniqueViewersPartial,
        public ?CarbonImmutable $updatedAt,
    ) {}

    /**
     * @param  array{capture_started_on: string|null, starts_before_capture: bool, unique_viewers_from: string|null, unique_viewers_partial: bool, updated_at: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            captureStartedOn: Figure::nullableString($data['capture_started_on'] ?? null),
            startsBeforeCapture: (bool) $data['starts_before_capture'],
            uniqueViewersFrom: Figure::nullableString($data['unique_viewers_from'] ?? null),
            uniqueViewersPartial: (bool) $data['unique_viewers_partial'],
            updatedAt: Parse::nullableTimestamp($data['updated_at'] ?? null),
        );
    }
}
