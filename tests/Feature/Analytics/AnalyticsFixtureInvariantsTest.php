<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Tests\Feature\Analytics\AnalyticsApiFixtures as Api;

/**
 * The JSON fixtures stand in for the real API, so each one must obey the rules of contract section 10.
 * A fixture that breaks them teaches the mapping and page tests a behaviour the API never has.
 */
const FIXTURE_COUNTS = ['impressions', 'views', 'captured_views', 'watched_seconds', 'finishes'];

/**
 * @param  array<string, mixed>  $metrics
 */
function assertMetricsConsistent(array $metrics): void
{
    expect($metrics['views'])->toBeLessThanOrEqual($metrics['impressions'] > 0 ? $metrics['impressions'] : $metrics['views'])
        ->and($metrics['captured_views'])->toBeLessThanOrEqual($metrics['views'])
        ->and($metrics['finishes'])->toBeLessThanOrEqual($metrics['captured_views']);

    if ($metrics['captured_views'] === 0) {
        expect($metrics['average_watched_seconds'])->toBeNull()
            ->and($metrics['average_percent_watched'])->toBeNull()
            ->and($metrics['completion_rate'])->toBeNull();
    } else {
        expect($metrics['average_watched_seconds'])->toBe(intdiv($metrics['watched_seconds'], $metrics['captured_views']))
            ->and($metrics['completion_rate'])->toBe(round($metrics['finishes'] * 100 / $metrics['captured_views'], 2));
    }

    expect($metrics['play_rate'])->toBe($metrics['impressions'] > 0 ? round($metrics['views'] * 100 / $metrics['impressions'], 2) : null);
}

/**
 * @param  list<array<string, mixed>>  $metricsList
 * @param  array<string, mixed>  $total
 */
function assertCountsSumTo(array $metricsList, array $total): void
{
    foreach (FIXTURE_COUNTS as $key) {
        expect(array_sum(array_column($metricsList, $key)))->toBe($total[$key], $key);
    }
}

dataset('analytics fixtures', ['overview', 'videos', 'engagement', 'retention', 'dimension-source', 'dates', 'bandwidth']);

it('has a coherent envelope in every fixture', function (string $name): void {
    $body = Api::fixture($name);
    $range = $body['range'];
    $coverage = $body['coverage'];
    $from = CarbonImmutable::parse($range['from']);
    $to = CarbonImmutable::parse($range['to']);

    expect((int) $from->diffInDays($to) + 1)->toBe($range['days'])
        ->and($from->lessThanOrEqualTo($to))->toBeTrue()
        ->and($coverage['starts_before_capture'])->toBe($coverage['capture_started_on'] !== null && $range['from'] < $coverage['capture_started_on'])
        ->and($coverage['unique_viewers_partial'])->toBe($range['from'] < $coverage['unique_viewers_from']);
})->with('analytics fixtures');

it('keeps the overview comparable flags, daily rows and totals consistent', function (): void {
    $body = Api::fixture('overview');
    $range = $body['range'];
    $coverage = $body['coverage'];
    $previous = $body['previous'];
    $from = CarbonImmutable::parse($range['from']);

    expect($previous['to'])->toBe($from->subDay()->format('Y-m-d'))
        ->and((int) CarbonImmutable::parse($previous['from'])->diffInDays($previous['to']) + 1)->toBe($range['days'])
        ->and($previous['views_comparable'])->toBe($coverage['capture_started_on'] === null || $previous['from'] >= $coverage['capture_started_on'])
        ->and($previous['metrics']['unique_viewers'] === null)->toBe($previous['from'] < $coverage['unique_viewers_from'])
        ->and($previous['unique_viewers_comparable'])->toBe($previous['views_comparable'] && $previous['metrics']['unique_viewers'] !== null);

    expect($body['daily'])->toHaveCount($range['days']);

    foreach ($body['daily'] as $index => $day) {
        expect($day['date'])->toBe($from->addDays($index)->format('Y-m-d'));
        assertMetricsConsistent($day['metrics']);
    }

    assertMetricsConsistent($body['current']);
    assertMetricsConsistent($previous['metrics']);
    assertCountsSumTo(array_column($body['daily'], 'metrics'), $body['current']);
});

it('keeps the videos totals equal to the sum of the rows', function (): void {
    $body = Api::fixture('videos');
    $metrics = array_column($body['data'], 'metrics');

    foreach ($metrics as $row) {
        assertMetricsConsistent($row);
    }

    assertMetricsConsistent($body['total']);
    assertCountsSumTo($metrics, $body['total']);
    expect($body['total_rows'])->toBe(count($body['data']));
});

it('keeps the engagement totals equal to the sum of the rows and the marks ordered', function (): void {
    $body = Api::fixture('engagement');

    foreach ([...$body['data'], $body['total']] as $row) {
        expect($row['reached_25'])->toBeLessThanOrEqual($row['captured_views'])
            ->and($row['reached_50'])->toBeLessThanOrEqual($row['reached_25'])
            ->and($row['reached_75'])->toBeLessThanOrEqual($row['reached_50'])
            ->and($row['reached_100'])->toBeLessThanOrEqual($row['reached_75'])
            ->and($row['completion_rate'])->toBe($row['captured_views'] > 0 ? round($row['reached_100'] * 100 / $row['captured_views'], 2) : null);
    }

    foreach (['captured_views', 'reached_25', 'reached_50', 'reached_75', 'reached_100'] as $key) {
        expect(array_sum(array_column($body['data'], $key)))->toBe($body['total'][$key], $key);
    }

    expect($body['total_rows'])->toBe(count($body['data']));
});

it('keeps the retention curves at 100 points of 0 to 100 percent', function (): void {
    foreach (Api::fixture('retention')['curves'] as $curve) {
        expect($curve['captured_views'])->toBeGreaterThan(0)
            ->and($curve['points'])->toHaveCount(100);

        foreach ($curve['points'] as $point) {
            expect($point)->toBeFloat()->toBeBetween(0.0, 100.0);
        }
    }
});

it('keeps the dimension shares rounded alone and the rows summing to the total', function (): void {
    $body = Api::fixture('dimension-source');

    foreach ($body['data'] as $row) {
        expect($row['share'])->toBe(round($row['views'] * 100 / $body['total_views'], 2));
    }

    expect(array_sum(array_column($body['data'], 'views')))->toBe($body['total_views'])
        ->and($body['total_rows'])->toBe(count($body['data']));
});

it('keeps the dates buckets ordered on ISO Mondays, inside the range, summing to the total', function (): void {
    $body = Api::fixture('dates');
    $range = $body['range'];
    $expectedFirst = $range['from'];

    expect($body['by'])->toBe('week');

    foreach ($body['data'] as $bucket) {
        expect(CarbonImmutable::parse($bucket['period'])->isoWeekday())->toBe(1)
            ->and($bucket['first_day'])->toBe($expectedFirst)
            ->and($bucket['first_day'])->toBeGreaterThanOrEqual($range['from'])
            ->and($bucket['last_day'])->toBeLessThanOrEqual($range['to'])
            ->and($bucket['period'])->toBeLessThanOrEqual($bucket['first_day']);
        assertMetricsConsistent($bucket['metrics']);
        $expectedFirst = CarbonImmutable::parse($bucket['last_day'])->addDay()->format('Y-m-d');
    }

    expect($expectedFirst)->toBe(CarbonImmutable::parse($range['to'])->addDay()->format('Y-m-d'));
    assertCountsSumTo(array_column($body['data'], 'metrics'), $body['total']);
});

it('keeps the bandwidth buckets inside the range with correct partial flags and a matching total', function (): void {
    $body = Api::fixture('bandwidth');
    $range = $body['range'];

    expect($body['by'])->toBe('month');

    foreach ($body['data'] as $bucket) {
        $monthStart = CarbonImmutable::parse($bucket['period'].'-01');

        expect($bucket['first_day'])->toBeGreaterThanOrEqual($range['from'])
            ->and($bucket['last_day'])->toBeLessThanOrEqual($range['to'])
            ->and($bucket['partial'])->toBe($bucket['first_day'] !== $monthStart->format('Y-m-d') || $bucket['last_day'] !== $monthStart->endOfMonth()->format('Y-m-d'))
            ->and($bucket['transfer_bytes'])->toBeInt();
    }

    expect(array_sum(array_column($body['data'], 'transfer_bytes')))->toBe($body['total_transfer_bytes'])
        ->and($body['data'][0]['first_day'])->toBe($range['from'])
        ->and($body['data'][array_key_last($body['data'])]['last_day'])->toBe($range['to']);
});
