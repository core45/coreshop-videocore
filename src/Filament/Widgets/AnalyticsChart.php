<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Widgets;

use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Data\Analytics\BandwidthRow;
use Core45\VideoCore\Data\Analytics\DatedMetrics;
use Core45\VideoCore\Data\Analytics\RetentionCurve;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Support\AdminAbilities;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/**
 * One analytics chart, drawn by Filament's own chart widget (Chart.js bundled with Filament, no CDN). The
 * analytics page renders it with the current filters, keyed by them, so a filter change mounts a new chart.
 * It reads the same reports as the page (the client caches them) and draws nothing for a user without
 * `videocore_access` or when the API fails (the page shows the failure).
 */
final class AnalyticsChart extends ChartWidget
{
    /** @var list<string> */
    public const array REPORTS = ['overview', 'dates', 'bandwidth', 'retention'];

    #[Locked]
    public string $report = 'overview';

    /** @var array<string, mixed> */
    #[Locked]
    public array $filters = [];

    protected ?string $maxHeight = '300px';

    /** The reports change only with the filters, which mount a new chart: no polling. */
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Gate::allows(AdminAbilities::access());
    }

    public function getHeading(): string
    {
        return (string) __(match ($this->report) {
            'dates' => 'videocore::analytics.dates.chart_label',
            'bandwidth' => 'videocore::analytics.bandwidth.chart_label',
            'retention' => 'videocore::analytics.retention.chart_label',
            default => 'videocore::analytics.overview.chart_label',
        });
    }

    protected function getType(): string
    {
        return $this->report === 'bandwidth' ? 'bar' : 'line';
    }

    /**
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<float|int|null>}>}
     */
    protected function getData(): array
    {
        $empty = ['labels' => [], 'datasets' => []];

        if (! self::canView() || ! in_array($this->report, self::REPORTS, true)) {
            return $empty;
        }

        $query = AnalyticsQuery::fromInput($this->filters);
        $api = resolve(VideoCoreAnalyticsApi::class);

        try {
            return match ($this->report) {
                'dates' => self::metricsChart($api->dates($query)->rows),
                'bandwidth' => self::bandwidthChart($api->bandwidth($query)->rows),
                'retention' => self::retentionChart($api->retention($query)->curves),
                default => self::metricsChart($api->overview($query)->daily),
            };
        } catch (VideoCoreException) {
            return $empty;
        }
    }

    /**
     * @param  list<DatedMetrics>  $rows
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<float|int|null>}>}
     */
    private static function metricsChart(array $rows): array
    {
        return [
            'labels' => array_map(static fn (DatedMetrics $row): string => $row->period, $rows),
            'datasets' => [
                ['label' => (string) __('videocore::analytics.metrics.views'), 'data' => array_map(static fn (DatedMetrics $row): int => $row->metrics->views, $rows)],
                ['label' => (string) __('videocore::analytics.metrics.impressions'), 'data' => array_map(static fn (DatedMetrics $row): int => $row->metrics->impressions, $rows)],
                ['label' => (string) __('videocore::analytics.metrics.unique_viewers'), 'data' => array_map(static fn (DatedMetrics $row): ?int => $row->metrics->uniqueViewers, $rows)],
            ],
        ];
    }

    /**
     * @param  list<BandwidthRow>  $rows
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<float|int|null>}>}
     */
    private static function bandwidthChart(array $rows): array
    {
        return [
            'labels' => array_map(static fn (BandwidthRow $row): string => $row->period, $rows),
            'datasets' => [
                ['label' => (string) __('videocore::analytics.bandwidth.transfer_mb'), 'data' => array_map(static fn (BandwidthRow $row): float => round($row->transferBytes / 1_000_000, 2), $rows)],
            ],
        ];
    }

    /**
     * @param  list<RetentionCurve>  $curves
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<float|int|null>}>}
     */
    private static function retentionChart(array $curves): array
    {
        return [
            'labels' => array_map(static fn (int $step): string => $step.' %', range(0, 99)),
            'datasets' => array_map(static fn (RetentionCurve $curve): array => [
                'label' => $curve->title ?? $curve->videoId,
                'data' => array_map(static fn (float $point): float => round($point, 2), $curve->points),
            ], $curves),
        ];
    }
}
