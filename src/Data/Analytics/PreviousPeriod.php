<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * The period of equal length before the range, with the flags that say which changes may be shown.
 */
final readonly class PreviousPeriod
{
    public function __construct(
        public string $from,
        public string $to,
        public AnalyticsMetrics $metrics,
        public bool $viewsComparable,
        public bool $uniqueViewersComparable,
    ) {}

    /**
     * @param  array{from: string, to: string, metrics: array<string, mixed>, views_comparable: bool, unique_viewers_comparable: bool}  $data
     */
    public static function fromArray(array $data): self
    {
        /** @var array{impressions: int, views: int, captured_views: int, unique_viewers: int|null, watched_seconds: int, finishes: int, average_watched_seconds: int|null, average_percent_watched: float|int|null, completion_rate: float|int|null, play_rate: float|int|null} $metrics */
        $metrics = $data['metrics'];

        return new self(
            from: (string) $data['from'],
            to: (string) $data['to'],
            metrics: AnalyticsMetrics::fromArray($metrics),
            viewsComparable: (bool) $data['views_comparable'],
            uniqueViewersComparable: (bool) $data['unique_viewers_comparable'],
        );
    }
}
