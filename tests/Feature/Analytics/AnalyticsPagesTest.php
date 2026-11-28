<?php

declare(strict_types=1);

use Carbon\Carbon;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Analytics\AnalyticsApiFixtures;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

if (! function_exists('analyticsPagesBind')) {
    /**
     * Binds the fakes and the shared test state for a page test.
     */
    function analyticsPagesBind(?FakeVideoCoreAnalyticsApi $fake = null): FakeVideoCoreAnalyticsApi
    {
        $fake ??= new FakeVideoCoreAnalyticsApi;
        app()->instance(VideoCoreAnalyticsApi::class, $fake);
        app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

        return $fake;
    }
}

if (! function_exists('analyticsPagesGet')) {
    /**
     * @param  array<string, mixed>  $query
     */
    function analyticsPagesGet(string $routeName, array $query = []): TestResponse
    {
        return test()->actingAs(VideoCoreFixtures::admin())->get(route($routeName, $query));
    }
}

beforeEach(function (): void {
    view()->addNamespace('analyticstest', __DIR__.'/views');
    config(['videocore.admin.blade.layout' => 'analyticstest::layout']);
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    Carbon::setTestNow('2026-11-22 10:00:00');
    analyticsPagesBind();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

dataset('analyticsPagesRoutes', [
    'overview' => ['admin.videocore.analytics.index'],
    'videos' => ['admin.videocore.analytics.videos'],
    'engagement' => ['admin.videocore.analytics.engagement'],
    'retention' => ['admin.videocore.analytics.retention'],
    'regions' => ['admin.videocore.analytics.regions'],
    'devices' => ['admin.videocore.analytics.devices'],
    'sources' => ['admin.videocore.analytics.sources'],
    'dates' => ['admin.videocore.analytics.dates'],
    'bandwidth' => ['admin.videocore.analytics.bandwidth'],
]);

it('renders every analytics page with seeded data', function (string $routeName): void {
    analyticsPagesGet($routeName)->assertOk()->assertDontSee('videocore::analytics.');
})->with('analyticsPagesRoutes');

it('refuses staff without videocore_access on every analytics page', function (string $routeName): void {
    $this->actingAs(AnalyticsApiFixtures::deniedUser())->get(route($routeName))->assertForbidden();
})->with('analyticsPagesRoutes');

it('redirects a guest on every analytics page', function (string $routeName): void {
    Route::get('login', static fn (): string => 'login')->name('login');
    Route::getRoutes()->refreshNameLookups();

    $this->get(route($routeName))->assertRedirect();
})->with('analyticsPagesRoutes');

it('does not call the API when permission is denied', function (): void {
    $fake = analyticsPagesBind();

    $this->actingAs(AnalyticsApiFixtures::deniedUser())->get(route('admin.videocore.analytics.videos'))->assertForbidden();

    $fake->assertNotCalled('videos');
});

it('loads Chart.js exactly once with an integrity attribute on chart pages', function (string $routeName): void {
    $html = analyticsPagesGet($routeName)->assertOk()->getContent();

    expect(substr_count($html, 'chart.umd.min.js'))->toBe(1)
        ->and($html)->toMatch('/<script src="https:\/\/cdnjs\.cloudflare\.com[^"]*Chart\.js[^"]*chart\.umd\.min\.js" integrity="sha384-[^"]+" crossorigin="anonymous"/');
})->with(['admin.videocore.analytics.index', 'admin.videocore.analytics.retention', 'admin.videocore.analytics.dates', 'admin.videocore.analytics.bandwidth']);

it('prints a table of the same numbers for every chart', function (string $routeName): void {
    $html = analyticsPagesGet($routeName)->assertOk()->getContent();

    expect(substr_count($html, 'data-videocore-chart='))->toBeGreaterThan(0)
        ->and(substr_count($html, '<table'))->toBeGreaterThanOrEqual(substr_count($html, 'data-videocore-chart='));
})->with(['admin.videocore.analytics.index', 'admin.videocore.analytics.retention', 'admin.videocore.analytics.dates', 'admin.videocore.analytics.bandwidth']);

it('round-trips the filter bar: preset range, video and grouping stay selected', function (): void {
    $fake = analyticsPagesBind();
    $videoId = $fake->videoIds()[0];

    $html = analyticsPagesGet('admin.videocore.analytics.dates', ['range' => '90d', 'video_id' => $videoId, 'by' => 'week'])->assertOk()->getContent();

    expect($html)->toMatch('/<option value="90d"\s+selected/')
        ->and($html)->toMatch('/<option value="week"\s+selected/')
        ->and($fake->lastQuery()?->by)->toBe('week')
        ->and($fake->lastQuery()?->videoId)->toBe($videoId)
        ->and($html)->toContain('<option value="'.$videoId.'" selected>');
});

it('round-trips a custom range into the date inputs', function (): void {
    $html = analyticsPagesGet('admin.videocore.analytics.videos', ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31'])->assertOk()->getContent();

    expect($html)->toContain('name="from" id="vc-from"')
        ->and($html)->toContain('value="2026-10-01"')
        ->and($html)->toContain('value="2026-10-31"')
        ->and($html)->toMatch('/<option value="custom"\s+selected/');
});

it('drops from and to when the range is a preset', function (): void {
    $fake = analyticsPagesBind();

    analyticsPagesGet('admin.videocore.analytics.videos', ['range' => '7d', 'from' => '2026-10-01', 'to' => '2026-10-31'])->assertOk();

    expect($fake->lastQuery()?->from)->toBeNull()->and($fake->lastQuery()?->to)->toBeNull();
});

it('carries the selected videos of the retention page into the form', function (): void {
    $fake = analyticsPagesBind();
    [$first, $second] = $fake->videoIds();

    analyticsPagesGet('admin.videocore.analytics.retention', ['video_ids' => $first.','.$second])->assertOk();

    expect($fake->lastQuery()?->videoIds)->toBe([$first, $second]);
});

it('marks sources that are not on the approved list and only those', function (): void {
    $fake = analyticsPagesBind();
    $rows = $fake->dimension(Dimension::Source, new AnalyticsQuery)->rows;
    $notApproved = count(array_filter($rows, static fn ($row): bool => $row->onApprovedList === false));

    $html = analyticsPagesGet('admin.videocore.analytics.sources')->assertOk()->getContent();

    expect(substr_count($html, __('videocore::analytics.dimension.source.not_approved')))->toBe($notApproved);
});

it('never marks regions as not approved', function (): void {
    $html = analyticsPagesGet('admin.videocore.analytics.regions')->assertOk()->getContent();

    expect($html)->not->toContain(__('videocore::analytics.dimension.source.not_approved'));
});

it('explains the bandwidth page: no per-video figure and no video filter', function (): void {
    $fake = analyticsPagesBind();

    $html = analyticsPagesGet('admin.videocore.analytics.bandwidth', ['video_id' => $fake->videoIds()[0]])->assertOk()->getContent();

    expect($html)->toContain(__('videocore::analytics.bandwidth.no_per_video'))
        ->and($html)->not->toContain('name="video_id"')
        ->and($fake->lastQuery()?->videoId)->toBeNull();
});

it('explains partial bandwidth periods', function (): void {
    analyticsPagesGet('admin.videocore.analytics.bandwidth', ['range' => '12m', 'by' => 'month'])
        ->assertOk()
        ->assertSee('<sup>*</sup>', false)
        ->assertSee(__('videocore::analytics.bandwidth.partial_note'));
});

it('passes the range and the video filter to the API', function (): void {
    $fake = analyticsPagesBind();
    $videoId = $fake->videoIds()[0];

    analyticsPagesGet('admin.videocore.analytics.videos', ['range' => '7d', 'video_id' => $videoId])->assertOk();

    expect($fake->lastQuery()?->range)->toBe('7d')
        ->and($fake->lastQuery()?->videoId)->toBe($videoId);
});
