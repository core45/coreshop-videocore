<?php

declare(strict_types=1);

use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Tests\Feature\Analytics\AnalyticsApiFixtures as Api;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Cache::flush();
    config(['videocore.cache.analytics_seconds' => 0]);
});

function analyticsClient(): VideoCoreAnalyticsApi
{
    return resolve(VideoCoreAnalyticsApi::class);
}

it('sends a GET with the bearer key to /analytics/overview and the default range', function (): void {
    Api::answer(Api::fixture('overview'));

    analyticsClient()->overview(new AnalyticsQuery);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Bearer '.Fixtures::apiKey())
        && $request->hasHeader('Accept', 'application/json')
        && str_starts_with($request->url(), Api::BASE.'/overview?'));
    expect(Api::lastQuery())->toBe(['range' => '30d']);
});

it('sends a custom range with from and to', function (): void {
    Api::answer(Api::fixture('overview'));

    analyticsClient()->overview(new AnalyticsQuery(range: 'custom', from: '2026-10-01', to: '2026-10-31'));

    expect(Api::lastQuery())->toBe(['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31']);
});

it('sends the video_id filter', function (): void {
    Api::answer(Api::fixture('overview'));

    analyticsClient()->overview(new AnalyticsQuery(range: '7d', videoId: Api::VIDEO_ID));

    expect(Api::lastQuery())->toBe(['range' => '7d', 'video_id' => Api::VIDEO_ID]);
});

it('requests the paged reports with page and per_page', function (string $method, string $path, string $fixture): void {
    Api::answer(Api::fixture($fixture));

    analyticsClient()->{$method}(new AnalyticsQuery(range: '90d', page: 3, perPage: 10));

    expect(Api::lastPath())->toBe('/api/v1/analytics/'.$path)
        ->and(Api::lastQuery())->toBe(['range' => '90d', 'page' => '3', 'per_page' => '10']);
})->with([
    'videos' => ['videos', 'videos', 'videos'],
    'engagement' => ['engagement', 'engagement', 'engagement'],
]);

it('requests every dimension on its own path with paging', function (Dimension $dimension): void {
    Api::answer(array_replace(Api::fixture('dimension-source'), ['dimension' => $dimension->value]));

    analyticsClient()->dimension($dimension, new AnalyticsQuery(page: 2, perPage: 50));

    expect(Api::lastPath())->toBe('/api/v1/analytics/dimensions/'.$dimension->value)
        ->and(Api::lastQuery())->toBe(['range' => '30d', 'page' => '2', 'per_page' => '50']);
})->with([Dimension::Country, Dimension::Device, Dimension::Source]);

it('does not send paging or by to the overview', function (): void {
    Api::answer(Api::fixture('overview'));

    analyticsClient()->overview(new AnalyticsQuery(by: 'day', page: 2, perPage: 5));

    expect(Api::lastQuery())->toBe(['range' => '30d']);
});

it('joins video_ids with commas for the retention report', function (): void {
    Api::answer(Api::fixture('retention'));
    $second = '0198c7a2-0000-7000-8000-000000000002';

    analyticsClient()->retention(new AnalyticsQuery(videoIds: [Api::VIDEO_ID, $second]));

    expect(Api::lastPath())->toBe('/api/v1/analytics/retention')
        ->and(Api::lastQuery())->toBe(['range' => '30d', 'video_ids' => Api::VIDEO_ID.','.$second]);
});

it('sends by to the dates report', function (): void {
    Api::answer(Api::fixture('dates'));
    analyticsClient()->dates(new AnalyticsQuery(by: 'week'));
    expect(Api::lastPath())->toBe('/api/v1/analytics/dates')->and(Api::lastQuery())->toBe(['range' => '30d', 'by' => 'week']);
});

it('sends by to the bandwidth report', function (): void {
    Api::answer(Api::fixture('bandwidth'));
    analyticsClient()->bandwidth(new AnalyticsQuery(range: '12m', by: 'month'));
    expect(Api::lastPath())->toBe('/api/v1/analytics/bandwidth')->and(Api::lastQuery())->toBe(['range' => '12m', 'by' => 'month']);
});

it('leaves by out when none was asked for', function (): void {
    Api::answer(Api::fixture('dates'));

    analyticsClient()->dates(new AnalyticsQuery);

    expect(Api::lastQuery())->toBe(['range' => '30d']);
});

it('refuses a bandwidth request with a video_id locally and sends nothing', function (): void {
    Http::fake();

    $exception = Api::caught(fn () => analyticsClient()->bandwidth(new AnalyticsQuery(videoId: Api::VIDEO_ID)));

    expect($exception->reason)->toBe(Reason::VideoFilterNotSupported)->and($exception->status)->toBe(422);
    Http::assertNothingSent();
});

it('refuses what the contract forbids without sending a request', function (string $method, AnalyticsQuery $query, string $reason, ?string $errorField): void {
    Http::fake();

    $exception = Api::caught(fn () => analyticsClient()->{$method}($query));

    expect($exception->reason)->toBe($reason);
    if ($errorField !== null) {
        expect($exception->errors)->toHaveKey($errorField);
    }
    Http::assertNothingSent();
})->with(function (): array {
    $one = '0198c7a2-0000-7000-8000-000000000001';
    $two = '0198c7a2-0000-7000-8000-000000000002';

    return [
        'unknown range' => ['overview', new AnalyticsQuery(range: '1y'), Reason::InvalidRange, null],
        'empty range' => ['overview', new AnalyticsQuery(range: ''), Reason::InvalidRange, null],
        'custom without dates' => ['overview', new AnalyticsQuery(range: 'custom'), Reason::InvalidRange, null],
        'custom without to' => ['overview', new AnalyticsQuery(range: 'custom', from: '2026-10-01'), Reason::InvalidRange, null],
        'custom with an impossible date' => ['overview', new AnalyticsQuery(range: 'custom', from: '2026-02-30', to: '2026-03-01'), Reason::InvalidRange, null],
        'custom with a malformed date' => ['overview', new AnalyticsQuery(range: 'custom', from: '01.10.2026', to: '2026-10-31'), Reason::InvalidRange, null],
        'from with a preset' => ['overview', new AnalyticsQuery(range: '7d', from: '2026-10-01'), Reason::InvalidRange, null],
        'to with a preset' => ['videos', new AnalyticsQuery(to: '2026-10-01'), Reason::InvalidRange, null],
        'video id not a uuid' => ['overview', new AnalyticsQuery(videoId: 'abc'), Reason::VideoNotFound, null],
        'video id upper case' => ['overview', new AnalyticsQuery(videoId: strtoupper($one)), Reason::VideoNotFound, null],
        'video_ids not canonical' => ['retention', new AnalyticsQuery(videoIds: [$one, 'nope']), Reason::VideoNotFound, null],
        'video_ids with video_id' => ['retention', new AnalyticsQuery(videoId: $one, videoIds: [$two]), Reason::ValidationFailed, 'video_ids'],
        'video_ids duplicates' => ['retention', new AnalyticsQuery(videoIds: [$one, $one]), Reason::ValidationFailed, 'video_ids'],
        'video_ids empty entry' => ['retention', new AnalyticsQuery(videoIds: [$one, '']), Reason::ValidationFailed, 'video_ids'],
        'video_ids more than five' => ['retention', new AnalyticsQuery(videoIds: array_map(fn (int $n): string => sprintf('0198c7a2-0000-7000-8000-%012d', $n), range(1, 6))), Reason::ValidationFailed, 'video_ids'],
        'dates by hour' => ['dates', new AnalyticsQuery(by: 'hour'), Reason::ValidationFailed, 'by'],
        'bandwidth by week' => ['bandwidth', new AnalyticsQuery(by: 'week'), Reason::ValidationFailed, 'by'],
        'page zero' => ['videos', new AnalyticsQuery(page: 0), Reason::ValidationFailed, 'page'],
        'per_page zero' => ['engagement', new AnalyticsQuery(perPage: 0), Reason::ValidationFailed, 'per_page'],
        'per_page 101' => ['engagement', new AnalyticsQuery(perPage: 101), Reason::ValidationFailed, 'per_page'],
    ];
});

it('refuses a bad dimension query locally too', function (): void {
    Http::fake();

    $exception = Api::caught(fn () => analyticsClient()->dimension(Dimension::Country, new AnalyticsQuery(perPage: 500)));

    expect($exception->reason)->toBe(Reason::ValidationFailed);
    Http::assertNothingSent();
});

it('accepts the boundary values of the paging parameters', function (): void {
    Api::answer(Api::fixture('videos'));

    analyticsClient()->videos(new AnalyticsQuery(page: 1, perPage: 100));

    expect(Api::lastQuery())->toBe(['range' => '30d', 'page' => '1', 'per_page' => '100']);
});
