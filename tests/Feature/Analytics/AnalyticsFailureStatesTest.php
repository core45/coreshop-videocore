<?php

declare(strict_types=1);

use Carbon\Carbon;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

if (! function_exists('analyticsFailureGet')) {
    /**
     * @param  array<string, mixed>  $query
     */
    function analyticsFailureGet(FakeVideoCoreAnalyticsApi $fake, string $routeName = 'admin.videocore.analytics.videos', array $query = []): TestResponse
    {
        app()->instance(VideoCoreAnalyticsApi::class, $fake);
        app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

        return test()->actingAs(VideoCoreFixtures::admin())->get(route($routeName, $query));
    }
}

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    Carbon::setTestNow('2026-11-22 10:00:00');
    config(['videocore.api_key' => 'sk_super_secret_key_value']);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('shows the not configured state', function (): void {
    $response = analyticsFailureGet((new FakeVideoCoreAnalyticsApi)->failNextAsNotConfigured())->assertOk();

    $response->assertSee(__('videocore::analytics.failure.not_configured'));
    expect($response->getContent())->not->toContain('sk_super_secret_key_value')->not->toContain('Stack trace');
});

it('names the analytics:read ability when it is missing', function (): void {
    $response = analyticsFailureGet((new FakeVideoCoreAnalyticsApi)->withoutAbility())->assertOk();

    $response->assertSee('analytics:read')->assertSee(__('videocore::analytics.failure.ability_missing'));
    expect($response->getContent())->not->toContain('sk_super_secret_key_value')->not->toContain('Stack trace');
});

it('shows the retry time when rate limited', function (): void {
    $response = analyticsFailureGet((new FakeVideoCoreAnalyticsApi)->failNextWithReason('rate_limited', retryAfterSeconds: 42))->assertOk();

    $response->assertSee(__('videocore::analytics.failure.rate_limited'))
        ->assertSee(__('videocore::analytics.failure.retry_after', ['seconds' => 42]));
});

it('shows the unreachable state', function (): void {
    $response = analyticsFailureGet((new FakeVideoCoreAnalyticsApi)->failNextAsUnavailable())->assertOk();

    $response->assertSee(__('videocore::analytics.failure.unreachable'));
    expect($response->getContent())->not->toContain('sk_super_secret_key_value')->not->toContain('Stack trace');
});

it('maps an invalid range 422 onto the range field of the filter bar', function (): void {
    $response = analyticsFailureGet(
        (new FakeVideoCoreAnalyticsApi)->failNextWithReason('invalid_range', errors: ['range' => ['The range is not valid.']]),
    )->assertOk();

    $response->assertSee(__('videocore::analytics.failure.invalid_filter'))
        ->assertSee('The range is not valid.');
    expect($response->getContent())->toMatch('/id="vc-range" class="form-control is-invalid"/');
});

it('maps a validation failure onto the by field and keeps unmapped messages in the alert', function (): void {
    $response = analyticsFailureGet(
        (new FakeVideoCoreAnalyticsApi)->failNextWithReason('validation_failed', errors: ['by' => ['The by value is wrong.'], 'other_field' => ['Something else.']]),
        'admin.videocore.analytics.dates',
    )->assertOk();

    $response->assertSee('The by value is wrong.')->assertSee('Something else.');
    expect($response->getContent())->toMatch('/id="vc-by" class="form-control is-invalid"/');
});

it('rejects a local invalid range before the API and shows it on the filter bar', function (): void {
    $response = analyticsFailureGet(new FakeVideoCoreAnalyticsApi, query: ['range' => 'custom'])->assertOk();

    $response->assertSee(__('videocore::analytics.failure.invalid_filter'));
});

it('shows an unknown video as a video filter problem', function (): void {
    analyticsFailureGet(new FakeVideoCoreAnalyticsApi, query: ['video_id' => '0198c7a2-0000-7000-8000-0000000000ff'])
        ->assertOk()
        ->assertSee(__('videocore::analytics.failure.fields.video_not_found'));
});

it('shows a generic message for an unexpected API error without leaking details', function (): void {
    $response = analyticsFailureGet((new FakeVideoCoreAnalyticsApi)->failNextWithReason('internal_error', 'Boom at /var/www/secret.php', 500))->assertOk();

    $response->assertSee(__('videocore::analytics.failure.other'));
    expect($response->getContent())->not->toContain('/var/www/secret.php')->not->toContain('Stack trace');
});

it('renders every page in a failure state with status 200', function (string $routeName): void {
    $response = analyticsFailureGet((new FakeVideoCoreAnalyticsApi)->failNextAsUnavailable(), $routeName)->assertOk();

    expect($response->getContent())->not->toContain('Stack trace')->not->toContain('sk_super_secret_key_value');
})->with([
    'admin.videocore.analytics.index', 'admin.videocore.analytics.videos', 'admin.videocore.analytics.engagement',
    'admin.videocore.analytics.retention', 'admin.videocore.analytics.regions', 'admin.videocore.analytics.devices',
    'admin.videocore.analytics.sources', 'admin.videocore.analytics.dates', 'admin.videocore.analytics.bandwidth',
]);
