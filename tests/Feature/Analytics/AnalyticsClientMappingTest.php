<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Data\Analytics\DimensionRow;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Tests\Feature\Analytics\AnalyticsApiFixtures as Api;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Cache::flush();
    Sleep::fake();
    config(['videocore.cache.analytics_seconds' => 0]);
});

function analyticsMapper(): VideoCoreAnalyticsApi
{
    return resolve(VideoCoreAnalyticsApi::class);
}

it('maps the overview fixture with types and nulls preserved', function (): void {
    Api::answer(Api::fixture('overview'));

    $overview = analyticsMapper()->overview(new AnalyticsQuery);

    expect($overview->range->preset)->toBe('custom')
        ->and($overview->range->days)->toBe(43)
        ->and($overview->range->adjusted)->toBeTrue()
        ->and($overview->videoId)->toBeNull()
        ->and($overview->coverage->captureStartedOn)->toBe('2026-10-15')
        ->and($overview->coverage->startsBeforeCapture)->toBeTrue()
        ->and($overview->coverage->uniqueViewersPartial)->toBeFalse()
        ->and($overview->coverage->updatedAt)->toBeInstanceOf(CarbonImmutable::class)
        ->and($overview->coverage->updatedAt->toIso8601ZuluString())->toBe('2026-11-22T13:55:00Z')
        ->and($overview->current->impressions)->toBe(1200)
        ->and($overview->current->uniqueViewers)->toBe(180)
        ->and($overview->current->averageWatchedSeconds)->toBe(120)
        ->and($overview->current->averagePercentWatched)->toBeFloat()->toBe(58.14)
        ->and($overview->current->completionRate)->toBeFloat()->toBe(40.0)
        ->and($overview->previous->from)->toBe('2026-08-19')
        ->and($overview->previous->viewsComparable)->toBeFalse()
        ->and($overview->previous->uniqueViewersComparable)->toBeFalse()
        ->and($overview->previous->metrics->uniqueViewers)->toBeNull()
        ->and($overview->daily)->toHaveCount(43)
        ->and($overview->daily[0]->period)->toBe('2026-10-01')
        ->and($overview->daily[0]->firstDay)->toBe('2026-10-01')
        ->and($overview->daily[0]->metrics->averagePercentWatched)->toBeNull()
        ->and($overview->daily[1]->metrics->completionRate)->toBeNull()
        ->and($overview->daily[1]->metrics->playRate)->toBeNull()
        ->and($overview->daily[1]->metrics->views)->toBe(0);
});

it('keeps null coverage dates as null', function (): void {
    $body = Api::fixture('overview');
    $body['coverage'] = array_replace($body['coverage'], ['capture_started_on' => null, 'updated_at' => null, 'starts_before_capture' => false]);
    Api::answer($body);

    $overview = analyticsMapper()->overview(new AnalyticsQuery);

    expect($overview->coverage->captureStartedOn)->toBeNull()
        ->and($overview->coverage->updatedAt)->toBeNull()
        ->and($overview->coverage->startsBeforeCapture)->toBeFalse();
});

it('echoes the video_id filter', function (): void {
    $body = Api::fixture('overview');
    $body['video_id'] = Api::VIDEO_ID;
    Api::answer($body);

    expect(analyticsMapper()->overview(new AnalyticsQuery(videoId: Api::VIDEO_ID))->videoId)->toBe(Api::VIDEO_ID);
});

it('maps the videos fixture including a null title and uploaded_on', function (): void {
    Api::answer(Api::fixture('videos'));

    $report = analyticsMapper()->videos(new AnalyticsQuery);

    expect($report->rows)->toHaveCount(2)
        ->and($report->rows[0]->videoId)->toBe(Api::VIDEO_ID)
        ->and($report->rows[0]->title)->toBe('Lesson 1')
        ->and($report->rows[0]->uploadedOn)->toBe('2026-09-20')
        ->and($report->rows[0]->metrics->views)->toBe(420)
        ->and($report->rows[1]->title)->toBeNull()
        ->and($report->rows[1]->uploadedOn)->toBeNull()
        ->and($report->rows[1]->metrics->averagePercentWatched)->toBeNull()
        ->and($report->total->capturedViews)->toBe(300)
        ->and($report->page)->toBe(1)
        ->and($report->perPage)->toBe(25)
        ->and($report->totalRows)->toBe(2)
        ->and($report->lastPage())->toBe(1);
});

it('computes the last page from total_rows and per_page', function (int $total, int $perPage, int $expected): void {
    $body = Api::fixture('videos');
    $body['total_rows'] = $total;
    $body['per_page'] = $perPage;
    Api::answer($body);

    expect(analyticsMapper()->videos(new AnalyticsQuery)->lastPage())->toBe($expected);
})->with([
    'none' => [0, 25, 1],
    'exact' => [50, 25, 2],
    'one over' => [51, 25, 3],
    'single' => [1, 100, 1],
]);

it('maps the engagement fixture', function (): void {
    Api::answer(Api::fixture('engagement'));

    $report = analyticsMapper()->engagement(new AnalyticsQuery);

    expect($report->rows[0]->figures->capturedViews)->toBe(300)
        ->and($report->rows[0]->figures->averagePercentWatched)->toBeFloat()->toBe(58.14)
        ->and($report->rows[0]->figures->completionRate)->toBe(40.0)
        ->and($report->rows[0]->figures->reached25)->toBe(250)
        ->and($report->rows[0]->figures->reached100)->toBe(120)
        ->and($report->rows[1]->title)->toBeNull()
        ->and($report->rows[1]->figures->averagePercentWatched)->toBeNull()
        ->and($report->rows[1]->figures->completionRate)->toBeNull()
        ->and($report->rows[1]->figures->reached50)->toBe(0)
        ->and($report->total->reached75)->toBe(140)
        ->and($report->totalRows)->toBe(2);
});

it('maps the retention fixture to curves of exactly 100 float points', function (): void {
    Api::answer(Api::fixture('retention'));

    $report = analyticsMapper()->retention(new AnalyticsQuery);

    expect($report->curves)->toHaveCount(2)
        ->and($report->curves[0]->videoId)->toBe(Api::VIDEO_ID)
        ->and($report->curves[0]->capturedViews)->toBe(120)
        ->and($report->curves[0]->points)->toHaveCount(100)
        ->and($report->curves[0]->points[0])->toBeFloat()->toBe(100.0)
        ->and($report->curves[0]->points[99])->toBe(50.5)
        ->and($report->curves[1]->title)->toBeNull()
        ->and($report->curves[1]->points)->each->toBeFloat();
});

it('maps an empty retention report', function (): void {
    Api::answer(array_replace(Api::fixture('retention'), ['curves' => []]));

    expect(analyticsMapper()->retention(new AnalyticsQuery)->curves)->toBe([]);
});

it('maps the source dimension fixture with all three approved-list states', function (): void {
    Api::answer(Api::fixture('dimension-source'));

    $report = analyticsMapper()->dimension(Dimension::Source, new AnalyticsQuery);

    expect($report->dimension)->toBe('source')
        ->and($report->rows)->toHaveCount(3)
        ->and($report->rows[0]->key)->toBe('shop.example')
        ->and($report->rows[0]->views)->toBe(120)
        ->and($report->rows[0]->share)->toBeFloat()->toBe(85.71)
        ->and($report->rows[0]->watchedSeconds)->toBe(40000)
        ->and($report->rows[0]->onApprovedList)->toBeTrue()
        ->and($report->rows[1]->onApprovedList)->toBeFalse()
        ->and($report->rows[1]->averagePercentWatched)->toBeNull()
        ->and($report->rows[2]->key)->toBe('unknown')
        ->and($report->rows[2]->onApprovedList)->toBeNull()
        ->and($report->totalViews)->toBe(140)
        ->and($report->totalRows)->toBe(3)
        ->and($report->lastPage())->toBe(1);
});

it('maps a country dimension whose rows have a null approved-list state', function (): void {
    $body = Api::fixture('dimension-source');
    $body['dimension'] = 'country';
    $body['data'] = [['key' => 'PL', 'label' => 'Poland', 'views' => 10, 'share' => 100, 'watched_seconds' => 5,
        'average_percent_watched' => 10, 'on_approved_list' => null]];
    Api::answer($body);

    $row = analyticsMapper()->dimension(Dimension::Country, new AnalyticsQuery)->rows[0];

    expect($row->onApprovedList)->toBeNull()
        ->and($row->share)->toBeFloat()->toBe(100.0)
        ->and($row->averagePercentWatched)->toBeFloat()->toBe(10.0);
});

it('maps the dates fixture', function (): void {
    Api::answer(Api::fixture('dates'));

    $report = analyticsMapper()->dates(new AnalyticsQuery);

    expect($report->by)->toBe('week')
        ->and($report->rows)->toHaveCount(7)
        ->and($report->rows[6]->period)->toBe('2026-11-09')
        ->and($report->rows[6]->lastDay)->toBe('2026-11-12')
        ->and($report->rows[0]->period)->toBe('2026-09-28')
        ->and($report->rows[0]->firstDay)->toBe('2026-10-01')
        ->and($report->rows[0]->lastDay)->toBe('2026-10-04')
        ->and($report->rows[1]->metrics->averageWatchedSeconds)->toBeNull()
        ->and($report->total->views)->toBe(420);
});

it('maps the bandwidth fixture with integer bytes and the partial flag', function (): void {
    Api::answer(Api::fixture('bandwidth'));

    $report = analyticsMapper()->bandwidth(new AnalyticsQuery(by: 'month'));

    expect($report->by)->toBe('month')
        ->and($report->rows[0]->transferBytes)->toBeInt()->toBe(1073741824)
        ->and($report->rows[0]->partial)->toBeFalse()
        ->and($report->rows[1]->period)->toBe('2026-11')
        ->and($report->rows[1]->partial)->toBeTrue()
        ->and($report->totalTransferBytes)->toBe(6442450944);
});

it('maps API errors to their reason, status and errors', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::InvalidRange, 'Bad range.', ['errors' => ['range' => ['Nope.']]]), 422)]);

    $exception = Api::caught(fn () => analyticsMapper()->overview(new AnalyticsQuery));

    expect($exception->reason)->toBe(Reason::InvalidRange)
        ->and($exception->status)->toBe(422)
        ->and($exception->errors)->toBe(['range' => ['Nope.']]);
});

it('maps a missing ability to ability_missing', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::AbilityMissing, 'The API key lacks the analytics:read ability.'), 403)]);

    $exception = Api::caught(fn () => analyticsMapper()->videos(new AnalyticsQuery));

    expect($exception->reason)->toBe(Reason::AbilityMissing)->and($exception->status)->toBe(403);
});

it('surfaces a long Retry-After of a 429 without waiting', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::RateLimited), 429, ['Retry-After' => '45'])]);

    $exception = Api::caught(fn () => analyticsMapper()->overview(new AnalyticsQuery));

    expect($exception->isRateLimited())->toBeTrue()->and($exception->retryAfterSeconds)->toBe(45);
    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('maps a 503 to an API exception', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::AccountUsageUnavailable), 503)]);

    $exception = Api::caught(fn () => analyticsMapper()->dates(new AnalyticsQuery));

    expect($exception->status)->toBe(503)->and($exception->reason)->toBe(Reason::AccountUsageUnavailable);
});

it('raises VideoCoreUnavailable when the connection fails', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect'));

    expect(fn () => analyticsMapper()->overview(new AnalyticsQuery))->toThrow(VideoCoreUnavailable::class);
});

it('raises VideoCoreNotConfigured when no key is set', function (): void {
    config(['videocore.url' => null, 'videocore.api_key' => null]);
    Http::fake();

    expect(fn () => analyticsMapper()->overview(new AnalyticsQuery))->toThrow(VideoCoreNotConfigured::class);
    Http::assertNothingSent();
});

it('turns a body that does not match the contract into unrecognised_response', function (string $method): void {
    Api::answer(['unexpected' => true]);

    $exception = Api::caught(fn () => analyticsMapper()->{$method}(new AnalyticsQuery));

    expect($exception->reason)->toBe(Reason::UnrecognisedResponse);
})->with(['overview', 'videos', 'engagement', 'retention', 'dates', 'bandwidth']);

it('turns a non-contract body of a dimension into unrecognised_response', function (): void {
    Api::answer(['unexpected' => true]);

    expect(Api::caught(fn () => analyticsMapper()->dimension(Dimension::Device, new AnalyticsQuery))->reason)->toBe(Reason::UnrecognisedResponse);
});

it('turns an HTML body into unrecognised_response', function (): void {
    Http::fake(['*' => Http::response('<html>Welcome</html>', 200)]);

    expect(Api::caught(fn () => analyticsMapper()->overview(new AnalyticsQuery))->reason)->toBe(Reason::UnrecognisedResponse);
});

it('keeps a null share null instead of turning it into 0 (the contract types share as number or null)', function (): void {
    $body = Api::fixture('dimension-source');
    $body['dimension'] = 'device';
    $body['data'] = [['key' => 'desktop', 'label' => 'Desktop', 'views' => 0, 'share' => null, 'watched_seconds' => 0,
        'average_percent_watched' => null, 'on_approved_list' => null]];
    Api::answer($body);

    $row = analyticsMapper()->dimension(Dimension::Device, new AnalyticsQuery)->rows[0];

    expect($row->share)->toBeNull();
});

it('renders a row without a share as a dash, not as 0 percent', function (): void {
    $row = new DimensionRow('desktop', 'Desktop', 0, null, 0, null, null);

    $html = view('videocore::admin.analytics.partials.dimension-table', ['rows' => [$row], 'dimension' => Dimension::Device, 'first' => 1])->render();

    expect($html)->toContain('&mdash;')->and($html)->not->toContain('0,00 %');
});
