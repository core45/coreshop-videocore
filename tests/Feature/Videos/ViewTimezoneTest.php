<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Analytics\AnalyticsCoverage;
use Core45\VideoCore\Data\Analytics\AnalyticsRange;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('prints the analytics "updated at" time in the app time zone', function (): void {
    config(['app.timezone' => 'Europe/Warsaw']);
    $coverage = new AnalyticsCoverage(null, false, null, false, CarbonImmutable::parse('2026-11-30T23:30:00Z'));
    $range = new AnalyticsRange('last_30_days', '2026-11-01', '2026-11-30', 30, false);

    $html = view('videocore::admin.analytics.partials.notices', ['range' => $range, 'coverage' => $coverage])->render();

    expect($html)->toContain('01.12.2026 00:30')->not->toContain('30.11.2026 23:30');
});

it('prints the billing period on the connection page in the app time zone', function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    Cache::flush();
    config(['videocore.url' => VideoCoreFixtures::URL, 'app.timezone' => 'Europe/Warsaw']);
    app()->instance(VideoCoreApi::class, (new FakeVideoCoreApi)->seedAccount([
        'period' => ['starts_at' => '2026-10-31T23:30:00Z', 'ends_at' => '2026-11-30T23:30:00Z'],
    ]));

    $this->actingAs(VideoCoreFixtures::admin(false))
        ->get(route('admin.videocore.connection'))
        ->assertOk()
        ->assertSee('01.11.2026')
        ->assertSee('01.12.2026')
        ->assertDontSee('31.10.2026')
        ->assertDontSee('30.11.2026');
});
