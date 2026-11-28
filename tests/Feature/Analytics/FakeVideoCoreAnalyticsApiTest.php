<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Tests\Feature\Analytics\AnalyticsApiFixtures as Api;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-22 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('can be bound in place of the client', function (): void {
    app()->instance(VideoCoreAnalyticsApi::class, $fake = new FakeVideoCoreAnalyticsApi);

    expect(app(VideoCoreAnalyticsApi::class))->toBe($fake);
});

it('is deterministic for the same seed and different for another', function (): void {
    $query = new AnalyticsQuery(range: '7d');

    $a = (new FakeVideoCoreAnalyticsApi(7))->overview($query);
    $b = (new FakeVideoCoreAnalyticsApi(7))->overview($query);
    $c = (new FakeVideoCoreAnalyticsApi(8))->overview($query);

    expect($a)->toEqual($b)->and($c->current)->not->toEqual($a->current);
});

it('answers every endpoint with a consistent shape', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;
    $query = new AnalyticsQuery(range: '7d');

    $overview = $fake->overview($query);
    expect($overview->range->days)->toBe(7)
        ->and($overview->range->to)->toBe('2026-11-22')
        ->and($overview->daily)->toHaveCount(7)
        ->and($overview->current->views)->toBeGreaterThanOrEqual($overview->current->capturedViews);

    $videos = $fake->videos($query);
    expect($videos->rows)->toHaveCount(3)->and($videos->totalRows)->toBe(3);

    $engagement = $fake->engagement($query);
    expect($engagement->rows)->toHaveCount(3);
    foreach ($engagement->rows as $row) {
        expect($row->figures->reached25)->toBeGreaterThanOrEqual($row->figures->reached50)
            ->and($row->figures->reached50)->toBeGreaterThanOrEqual($row->figures->reached75)
            ->and($row->figures->reached75)->toBeGreaterThanOrEqual($row->figures->reached100);
    }

    $dates = $fake->dates($query);
    expect($dates->by)->toBe('day')->and($dates->rows)->toHaveCount(7);

    $bandwidth = $fake->bandwidth($query);
    expect($bandwidth->by)->toBe('day')
        ->and($bandwidth->totalTransferBytes)->toBe(array_sum(array_map(fn ($row): int => $row->transferBytes, $bandwidth->rows)));
});

it('resolves the ranges as the contract says', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;

    $twelve = $fake->overview(new AnalyticsQuery(range: '12m'))->range;
    expect($twelve->from)->toBe('2025-11-23')->and($twelve->to)->toBe('2026-11-22');

    $custom = $fake->overview(new AnalyticsQuery(range: 'custom', from: '2026-10-31', to: '2026-10-01'))->range;
    expect($custom->from)->toBe('2026-10-01')->and($custom->to)->toBe('2026-10-31')->and($custom->adjusted)->toBeTrue();

    $clamped = $fake->overview(new AnalyticsQuery(range: 'custom', from: '2020-01-01', to: '2026-11-22'))->range;
    expect($clamped->from)->toBe('2025-11-23')->and($clamped->adjusted)->toBeTrue();

    $plain = $fake->overview(new AnalyticsQuery(range: 'custom', from: '2026-10-01', to: '2026-10-31'))->range;
    expect($plain->adjusted)->toBeFalse();
});

it('picks the default by from the range length', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;

    expect($fake->dates(new AnalyticsQuery(range: '30d'))->by)->toBe('day')
        ->and($fake->dates(new AnalyticsQuery(range: '90d'))->by)->toBe('week')
        ->and($fake->dates(new AnalyticsQuery(range: '12m'))->by)->toBe('month')
        ->and($fake->bandwidth(new AnalyticsQuery(range: '90d'))->by)->toBe('day')
        ->and($fake->bandwidth(new AnalyticsQuery(range: '12m'))->by)->toBe('month');
});

it('marks a clipped month partial in the bandwidth report', function (): void {
    $report = (new FakeVideoCoreAnalyticsApi)->bandwidth(new AnalyticsQuery(range: '12m', by: 'month'));

    expect($report->rows[0]->partial)->toBeTrue()
        ->and($report->rows[1]->partial)->toBeFalse()
        ->and($report->rows[array_key_last($report->rows)]->partial)->toBeTrue();
});

it('enforces the validation refusals of the contract', function (string $method, AnalyticsQuery $query, string $reason): void {
    $fake = new FakeVideoCoreAnalyticsApi;

    $exception = Api::caught(fn () => $fake->{$method}($query));

    expect($exception->reason)->toBe($reason);
})->with([
    'range' => ['overview', new AnalyticsQuery(range: '1y'), Reason::InvalidRange],
    'custom without dates' => ['videos', new AnalyticsQuery(range: 'custom'), Reason::InvalidRange],
    'bandwidth with video' => ['bandwidth', new AnalyticsQuery(videoId: Api::VIDEO_ID), Reason::VideoFilterNotSupported],
    'by' => ['dates', new AnalyticsQuery(by: 'hour'), Reason::ValidationFailed],
    'page' => ['videos', new AnalyticsQuery(page: 0), Reason::ValidationFailed],
    'per page' => ['engagement', new AnalyticsQuery(perPage: 101), Reason::ValidationFailed],
    'video ids with video id' => ['retention', new AnalyticsQuery(videoId: Api::VIDEO_ID, videoIds: [FakeVideoCoreAnalyticsApi::VIDEO_TWO]), Reason::ValidationFailed],
    'non canonical video' => ['overview', new AnalyticsQuery(videoId: 'nope'), Reason::VideoNotFound],
]);

it('answers 404 video_not_found for an unknown video on every endpoint but bandwidth', function (string $method): void {
    $fake = new FakeVideoCoreAnalyticsApi;
    $unknown = '0198c7a2-0000-7000-8000-0000000000ff';

    $exception = Api::caught(fn () => $fake->{$method}(new AnalyticsQuery(videoId: $unknown)));

    expect($exception->reason)->toBe(Reason::VideoNotFound)->and($exception->status)->toBe(404);
})->with(['overview', 'videos', 'engagement', 'retention', 'dates']);

it('answers 404 video_not_found for an unknown video of a dimension', function (): void {
    $exception = Api::caught(fn () => (new FakeVideoCoreAnalyticsApi)->dimension(Dimension::Country, new AnalyticsQuery(videoId: '0198c7a2-0000-7000-8000-0000000000ff')));

    expect($exception->reason)->toBe(Reason::VideoNotFound);
});

it('answers 404 video_not_found for an unknown id inside video_ids', function (): void {
    $exception = Api::caught(fn () => (new FakeVideoCoreAnalyticsApi)->retention(new AnalyticsQuery(videoIds: [FakeVideoCoreAnalyticsApi::VIDEO_ONE, '0198c7a2-0000-7000-8000-0000000000ff'])));

    expect($exception->reason)->toBe(Reason::VideoNotFound);
});

it('filters by a known video', function (): void {
    $report = (new FakeVideoCoreAnalyticsApi)->videos(new AnalyticsQuery(videoId: FakeVideoCoreAnalyticsApi::VIDEO_TWO));

    expect($report->rows)->toHaveCount(1)->and($report->rows[0]->videoId)->toBe(FakeVideoCoreAnalyticsApi::VIDEO_TWO)
        ->and($report->videoId)->toBe(FakeVideoCoreAnalyticsApi::VIDEO_TWO);
});

it('pages and returns an empty page beyond the last with the true total', function (): void {
    $fake = (new FakeVideoCoreAnalyticsApi)->withVideos(array_combine(
        array_map(fn (int $n): string => sprintf('0198c7a2-0000-7000-8000-%012d', $n), range(1, 5)),
        ['A', 'B', 'C', 'D', 'E'],
    ));

    $first = $fake->videos(new AnalyticsQuery(page: 1, perPage: 2));
    $last = $fake->videos(new AnalyticsQuery(page: 3, perPage: 2));
    $beyond = $fake->videos(new AnalyticsQuery(page: 9, perPage: 2));

    expect($first->rows)->toHaveCount(2)->and($first->totalRows)->toBe(5)->and($first->lastPage())->toBe(3)
        ->and($last->rows)->toHaveCount(1)
        ->and($beyond->rows)->toBe([])->and($beyond->totalRows)->toBe(5)->and($beyond->page)->toBe(9)->and($beyond->perPage)->toBe(2);
});

it('orders videos by views descending', function (): void {
    $rows = (new FakeVideoCoreAnalyticsApi)->videos(new AnalyticsQuery)->rows;
    $views = array_map(fn ($row): int => $row->metrics->views, $rows);

    $sorted = $views;
    rsort($sorted);
    expect($views)->toBe($sorted);
});

it('picks the three most viewed videos for retention and follows video_ids order', function (): void {
    $fake = (new FakeVideoCoreAnalyticsApi)->withVideos([
        '0198c7a2-0000-7000-8000-000000000001' => 'A',
        '0198c7a2-0000-7000-8000-000000000002' => 'B',
        '0198c7a2-0000-7000-8000-000000000003' => 'C',
        '0198c7a2-0000-7000-8000-000000000004' => 'D',
    ]);

    $default = $fake->retention(new AnalyticsQuery);
    expect($default->curves)->toHaveCount(3);
    foreach ($default->curves as $curve) {
        expect($curve->points)->toHaveCount(100);
    }

    $ordered = $fake->retention(new AnalyticsQuery(videoIds: ['0198c7a2-0000-7000-8000-000000000004', '0198c7a2-0000-7000-8000-000000000002']));
    expect(array_map(fn ($curve): string => $curve->videoId, $ordered->curves))
        ->toBe(['0198c7a2-0000-7000-8000-000000000004', '0198c7a2-0000-7000-8000-000000000002']);
});

it('answers every dimension with consistent shares and approved-list states', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;

    $source = $fake->dimension(Dimension::Source, new AnalyticsQuery);
    expect($source->dimension)->toBe('source')
        ->and(round(array_sum(array_map(fn ($row): float => $row->share, $source->rows)), 1))->toBe(100.0);

    foreach ([Dimension::Country, Dimension::Device] as $dimension) {
        $report = $fake->dimension($dimension, new AnalyticsQuery);
        expect($report->dimension)->toBe($dimension->value);
        foreach ($report->rows as $row) {
            expect($row->onApprovedList)->toBeNull();
        }
    }
});

it('has an empty account with null ratios', function (): void {
    $fake = (new FakeVideoCoreAnalyticsApi)->withEmptyAccount();

    expect($fake->videos(new AnalyticsQuery)->rows)->toBe([])
        ->and($fake->videos(new AnalyticsQuery)->totalRows)->toBe(0)
        ->and($fake->overview(new AnalyticsQuery)->current->completionRate)->toBeNull()
        ->and($fake->overview(new AnalyticsQuery)->current->views)->toBe(0)
        ->and($fake->retention(new AnalyticsQuery)->curves)->toBe([]);
});

it('controls the comparability flags and the capture start', function (): void {
    $fake = (new FakeVideoCoreAnalyticsApi)
        ->withViewsComparable(false)
        ->withUniqueViewersComparable(false)
        ->withCaptureStartedOn('2026-11-10');

    $overview = $fake->overview(new AnalyticsQuery(range: '7d'));

    expect($overview->previous->viewsComparable)->toBeFalse()
        ->and($overview->previous->uniqueViewersComparable)->toBeFalse()
        ->and($overview->coverage->captureStartedOn)->toBe('2026-11-10');
});

it('records calls and asserts on them', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;
    $query = new AnalyticsQuery(range: '7d');

    $fake->assertNotCalled('overview');
    $fake->overview($query);
    $fake->overview($query);
    $fake->videos($query);

    $fake->assertCalled('overview', 2);
    $fake->assertCalled('videos');
    $fake->assertNotCalled('bandwidth');
    expect($fake->calls())->toHaveCount(3)
        ->and($fake->calls('overview'))->toHaveCount(2)
        ->and($fake->lastQuery())->toBe($query);
    expect(fn () => $fake->assertCalled('overview', 5))->toThrow(AssertionFailedError::class);
    expect(fn () => $fake->assertNotCalled('videos'))->toThrow(AssertionFailedError::class);
});

it('has no last query before the first call', function (): void {
    expect((new FakeVideoCoreAnalyticsApi)->lastQuery())->toBeNull();
});

it('raises queued failures once and in order', function (): void {
    $fake = (new FakeVideoCoreAnalyticsApi)
        ->failNextWithReason(Reason::RateLimited, retryAfterSeconds: 30)
        ->failNextAsUnavailable()
        ->failNextAsNotConfigured();

    $limited = Api::caught(fn () => $fake->overview(new AnalyticsQuery));
    expect($limited->reason)->toBe(Reason::RateLimited)->and($limited->status)->toBe(429)->and($limited->retryAfterSeconds)->toBe(30);
    expect(fn () => $fake->overview(new AnalyticsQuery))->toThrow(VideoCoreUnavailable::class);
    expect(fn () => $fake->overview(new AnalyticsQuery))->toThrow(VideoCoreNotConfigured::class);

    expect($fake->overview(new AnalyticsQuery)->range->days)->toBe(30);
});

it('raises a queued failure carrying errors and a custom status', function (): void {
    $fake = (new FakeVideoCoreAnalyticsApi)->failNextWithReason(Reason::ValidationFailed, 'Bad.', errors: ['page' => ['Nope.']]);

    $exception = Api::caught(fn () => $fake->videos(new AnalyticsQuery));

    expect($exception->errors)->toBe(['page' => ['Nope.']])->and($exception->status)->toBe(422);
});

it('raises a queued exception as given', function (): void {
    $exception = VideoCoreApiException::forReason(Reason::AccountUsageUnavailable);
    $fake = (new FakeVideoCoreAnalyticsApi)->failNextWith($exception);

    expect(fn () => $fake->dates(new AnalyticsQuery))->toThrow($exception);
});

it('refuses every call when the ability is missing', function (): void {
    $fake = (new FakeVideoCoreAnalyticsApi)->withoutAbility();

    foreach (['overview', 'videos', 'engagement', 'retention', 'dates', 'bandwidth'] as $method) {
        $exception = Api::caught(fn () => $fake->{$method}(new AnalyticsQuery));
        expect($exception->reason)->toBe(Reason::AbilityMissing)
            ->and($exception->status)->toBe(403)
            ->and($exception->getMessage())->toBe('The API key lacks the analytics:read ability.');
    }

    expect(fn () => $fake->dimension(Dimension::Device, new AnalyticsQuery))->toThrow(VideoCoreApiException::class);
});
