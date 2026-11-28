<?php

declare(strict_types=1);

use Core45\VideoCore\Analytics\AnalyticsEndpoint;
use Core45\VideoCore\Analytics\AnalyticsQuery;

it('reads the page query string leniently', function (): void {
    $query = AnalyticsQuery::fromInput([
        'range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'video_id' => 'abc',
        'video_ids' => 'a, b,c', 'by' => 'week', 'page' => '2', 'per_page' => '50', 'refresh' => '1',
    ]);

    expect($query->range)->toBe('custom')
        ->and($query->from)->toBe('2026-10-01')
        ->and($query->to)->toBe('2026-10-31')
        ->and($query->videoId)->toBe('abc')
        ->and($query->videoIds)->toBe(['a', 'b', 'c'])
        ->and($query->by)->toBe('week')
        ->and($query->page)->toBe(2)
        ->and($query->perPage)->toBe(50)
        ->and($query->refresh)->toBeTrue();
});

it('treats empty strings as null and ignores non-numeric paging', function (): void {
    $query = AnalyticsQuery::fromInput(['range' => '', 'from' => '', 'video_id' => '', 'video_ids' => '', 'by' => '', 'page' => 'abc', 'per_page' => '']);

    expect($query->range)->toBe('30d')
        ->and($query->from)->toBeNull()
        ->and($query->videoId)->toBeNull()
        ->and($query->videoIds)->toBe([])
        ->and($query->by)->toBeNull()
        ->and($query->page)->toBeNull()
        ->and($query->perPage)->toBeNull()
        ->and($query->refresh)->toBeFalse();
});

it('accepts video_ids as an array', function (): void {
    expect(AnalyticsQuery::fromInput(['video_ids' => ['a', 'b']])->videoIds)->toBe(['a', 'b']);
});

it('returns new instances from the with methods', function (): void {
    $base = new AnalyticsQuery;

    expect($base->withPage(3)->page)->toBe(3)
        ->and($base->page)->toBeNull()
        ->and($base->withPerPage(10)->perPage)->toBe(10)
        ->and($base->withPerPage(10)->withPerPage(null)->perPage)->toBeNull()
        ->and($base->withVideoId('x')->videoId)->toBe('x')
        ->and($base->withVideoId('x')->withVideoId(null)->videoId)->toBeNull()
        ->and($base->withVideoIds(['a', 'b'])->videoIds)->toBe(['a', 'b'])
        ->and($base->withBy('day')->by)->toBe('day')
        ->and($base->withBy('day')->withBy(null)->by)->toBeNull()
        ->and($base->withRefresh()->refresh)->toBeTrue()
        ->and($base->withRefresh()->withoutRefresh()->refresh)->toBeFalse();
});

it('keeps the other filters when one changes', function (): void {
    $query = (new AnalyticsQuery(range: '7d', videoId: 'x', by: 'day'))->withPage(2);

    expect($query->range)->toBe('7d')->and($query->videoId)->toBe('x')->and($query->by)->toBe('day');
});

it('builds the page query without defaults and without refresh', function (): void {
    expect((new AnalyticsQuery)->toPageQuery())->toBe([])
        ->and((new AnalyticsQuery(range: '7d', refresh: true))->toPageQuery())->toBe(['range' => '7d'])
        ->and((new AnalyticsQuery(range: '30d', from: '2026-10-01'))->toPageQuery())->toBe([])
        ->and((new AnalyticsQuery(range: 'custom', from: '2026-10-01', to: '2026-10-31'))->toPageQuery())
        ->toBe(['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31'])
        ->and((new AnalyticsQuery(videoId: 'x', videoIds: ['a', 'b'], by: 'day', page: 2, perPage: 10))->toPageQuery())
        ->toBe(['video_id' => 'x', 'video_ids' => 'a,b', 'by' => 'day', 'page' => 2, 'per_page' => 10]);
});

it('builds the API query per endpoint', function (AnalyticsEndpoint $endpoint, array $expected): void {
    $query = new AnalyticsQuery(range: 'custom', from: '2026-10-01', to: '2026-10-31', videoId: 'x', videoIds: ['a', 'b'], by: 'day', page: 2, perPage: 10);

    expect($query->toApiQuery($endpoint))->toBe($expected);
})->with([
    'overview' => [AnalyticsEndpoint::Overview, ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'video_id' => 'x']],
    'videos' => [AnalyticsEndpoint::Videos, ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'video_id' => 'x', 'page' => 2, 'per_page' => 10]],
    'engagement' => [AnalyticsEndpoint::Engagement, ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'video_id' => 'x', 'page' => 2, 'per_page' => 10]],
    'retention' => [AnalyticsEndpoint::Retention, ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'video_id' => 'x', 'video_ids' => 'a,b']],
    'dimension' => [AnalyticsEndpoint::Dimension, ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'video_id' => 'x', 'page' => 2, 'per_page' => 10]],
    'dates' => [AnalyticsEndpoint::Dates, ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'video_id' => 'x', 'by' => 'day']],
    'bandwidth' => [AnalyticsEndpoint::Bandwidth, ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'video_id' => 'x', 'by' => 'day']],
]);

it('always sends the range and only sends from and to for custom', function (): void {
    expect((new AnalyticsQuery(range: '90d'))->toApiQuery(AnalyticsEndpoint::Overview))->toBe(['range' => '90d']);
});

it('has the same cache key whatever refresh says and different keys for different filters', function (): void {
    $base = new AnalyticsQuery(range: '7d');

    expect($base->withRefresh()->cacheKey())->toBe($base->cacheKey())
        ->and($base->cacheKey())->toHaveLength(40)
        ->and($base->withPage(2)->cacheKey())->not->toBe($base->cacheKey())
        ->and((new AnalyticsQuery(range: '90d'))->cacheKey())->not->toBe($base->cacheKey());
});

it('keeps the preset list and the retention limit', function (): void {
    expect(AnalyticsQuery::PRESETS)->toBe(['7d', '30d', '90d', '12m', 'custom'])
        ->and(AnalyticsQuery::MAX_RETENTION_VIDEOS)->toBe(5);
});

it('accepts a valid query on every endpoint', function (AnalyticsEndpoint $endpoint): void {
    (new AnalyticsQuery(range: 'custom', from: '2026-02-28', to: '2026-03-01', page: 1, perPage: 100))->assertValid($endpoint);

    expect(true)->toBeTrue();
})->with(AnalyticsEndpoint::cases());
