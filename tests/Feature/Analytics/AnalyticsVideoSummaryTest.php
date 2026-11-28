<?php

declare(strict_types=1);

use Carbon\Carbon;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Illuminate\Support\Facades\Http;

if (! function_exists('analyticsSummaryRender')) {
    function analyticsSummaryRender(FakeVideoCoreAnalyticsApi $fake, ?string $videoId = null): string
    {
        app()->instance(VideoCoreAnalyticsApi::class, $fake);
        app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

        return view('videocore::admin.analytics.video-summary', ['videoId' => $videoId ?? $fake->videoIds()[0]])->render();
    }
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Carbon::setTestNow('2026-11-22 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('renders the three tiles, the trend table and the top lists for a video with data', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;
    $html = analyticsSummaryRender($fake);

    expect($html)->toContain(__('videocore::analytics.summary.title'))
        ->and($html)->toContain(__('videocore::analytics.metrics.views'))
        ->and($html)->toContain(__('videocore::analytics.metrics.unique_viewers'))
        ->and($html)->toContain(__('videocore::analytics.metrics.time_watched'))
        ->and($html)->toContain('data-videocore-chart=')
        ->and($html)->toContain('<table')
        ->and($html)->toContain(route('admin.videocore.analytics.index', ['video_id' => $fake->videoIds()[0]]));

    $fake->assertCalled('overview', 1);
    expect($fake->lastQuery())->not->toBeNull();
});

it('asks for the last 30 days of that one video', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;
    analyticsSummaryRender($fake);

    expect($fake->calls('overview')[0]['arguments']['query']->range)->toBe('30d')
        ->and($fake->calls('overview')[0]['arguments']['query']->videoId)->toBe($fake->videoIds()[0]);
});

it('degrades to a quiet notice when VideoCore is unreachable', function (): void {
    $html = analyticsSummaryRender((new FakeVideoCoreAnalyticsApi)->failNextAsUnavailable());

    expect($html)->toContain(__('videocore::analytics.summary.unavailable.unreachable'))
        ->and($html)->not->toContain('data-videocore-chart=')
        ->and($html)->not->toContain('Stack trace');
});

it('degrades to a notice naming analytics:read when the ability is missing', function (): void {
    $html = analyticsSummaryRender((new FakeVideoCoreAnalyticsApi)->withoutAbility());

    expect($html)->toContain('analytics:read')
        ->and($html)->toContain(__('videocore::analytics.summary.unavailable.ability_missing'));
});

it('degrades quietly when VideoCore is not configured', function (): void {
    $html = analyticsSummaryRender((new FakeVideoCoreAnalyticsApi)->failNextAsNotConfigured());

    expect($html)->toContain(__('videocore::analytics.summary.unavailable.not_configured'));
});

it('degrades quietly for a video the API does not know', function (): void {
    $html = analyticsSummaryRender(new FakeVideoCoreAnalyticsApi, '0198c7a2-0000-7000-8000-0000000000ff');

    expect($html)->toContain(__('videocore::analytics.summary.unavailable.other'))
        ->and($html)->not->toContain('Stack trace');
});
