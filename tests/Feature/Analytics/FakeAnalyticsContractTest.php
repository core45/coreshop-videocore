<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Analytics\AnalyticsApiFixtures as Api;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Http;

/**
 * The analytics fake against contract section 10 (shares, ISO weeks) and sections 3 and 4
 * (Retry-After), plus the seeding options for the null states.
 */
beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    Carbon::setTestNow('2026-11-22 10:00:00');
    CarbonImmutable::setTestNow('2026-11-22 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
    CarbonImmutable::setLocale('en');
});

it('rounds each dimension share alone, as the contract says', function (): void {
    $source = (new FakeVideoCoreAnalyticsApi)->dimension(Dimension::Source, new AnalyticsQuery);

    expect($source->rows)->not->toBeEmpty();

    foreach ($source->rows as $row) {
        expect($row->share)->toBe(round($row->views * 100 / $source->totalViews, 2));
    }
});

it('starts week buckets on the ISO Monday whatever the Carbon locale', function (string $locale): void {
    CarbonImmutable::setLocale($locale);

    $report = (new FakeVideoCoreAnalyticsApi)->dates(new AnalyticsQuery(range: '90d'));

    expect($report->by)->toBe('week');

    foreach ($report->rows as $row) {
        expect(CarbonImmutable::parse($row->period)->isoWeekday())->toBe(1);
    }

    expect($report->rows[array_key_last($report->rows)]->lastDay)->toBe('2026-11-22');
})->with(['en_US', 'ar', 'en_AU']);

it('carries a retry-after value with the queued rate limit failures unless one is given', function (): void {
    $limited = Api::caught(fn () => (new FakeVideoCoreAnalyticsApi)->failNextWithReason(Reason::RateLimited)->overview(new AnalyticsQuery));
    $unavailable = Api::caught(fn () => (new FakeVideoCoreAnalyticsApi)->failNextWithReason(Reason::RateLimiterUnavailable)->overview(new AnalyticsQuery));
    $explicit = Api::caught(fn () => (new FakeVideoCoreAnalyticsApi)->failNextWithReason(Reason::RateLimited, retryAfterSeconds: 7)->overview(new AnalyticsQuery));
    $other = Api::caught(fn () => (new FakeVideoCoreAnalyticsApi)->failNextWithReason(Reason::ValidationFailed)->overview(new AnalyticsQuery));

    expect($limited->retryAfterSeconds)->toBeInt()->toBeGreaterThan(0)
        ->and($unavailable->retryAfterSeconds)->toBe(5)
        ->and($explicit->retryAfterSeconds)->toBe(7)
        ->and($other->retryAfterSeconds)->toBeNull();
});

it('can seed null uploaded_on and null coverage.updated_at, and defaults to real values', function (): void {
    $videos = (new FakeVideoCoreAnalyticsApi)->withUnknownUploadedOn()->withUnknownUpdatedAt()->videos(new AnalyticsQuery);

    expect($videos->coverage->updatedAt)->toBeNull()->and($videos->rows)->not->toBeEmpty();

    foreach ($videos->rows as $row) {
        expect($row->uploadedOn)->toBeNull();
    }

    $default = (new FakeVideoCoreAnalyticsApi)->videos(new AnalyticsQuery);
    expect($default->coverage->updatedAt)->not->toBeNull()->and($default->rows[0]->uploadedOn)->not->toBeNull();
});

it('shows the default retry time of a queued rate limit failure on the page', function (): void {
    app()->instance(VideoCoreAnalyticsApi::class, (new FakeVideoCoreAnalyticsApi)->failNextWithReason(Reason::RateLimited));
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);
    config(['videocore.api_key' => 'sk_super_secret_key_value']);

    $this->actingAs(VideoCoreFixtures::admin())
        ->get(route('admin.videocore.analytics.videos'))
        ->assertOk()
        ->assertSee(__('videocore::analytics.failure.rate_limited'))
        ->assertSee(__('videocore::analytics.failure.retry_after', ['seconds' => 30]));
});

it('renders the videos page when uploaded_on and the roll-up time are unknown', function (): void {
    app()->instance(VideoCoreAnalyticsApi::class, (new FakeVideoCoreAnalyticsApi)->withUnknownUploadedOn()->withUnknownUpdatedAt());
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

    $this->actingAs(VideoCoreFixtures::admin())
        ->get(route('admin.videocore.analytics.videos'))
        ->assertOk()
        ->assertSee('Lesson 1')
        ->assertDontSee(__('videocore::analytics.notices.updated_at', ['time' => '']), false);
});
