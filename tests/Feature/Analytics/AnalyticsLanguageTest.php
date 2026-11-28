<?php

declare(strict_types=1);

use Carbon\Carbon;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;

if (! function_exists('analyticsLanguageKeys')) {
    /**
     * Flattens a translation array into dotted keys.
     *
     * @param  array<string, mixed>  $lines
     * @return list<string>
     */
    function analyticsLanguageKeys(array $lines, string $prefix = ''): array
    {
        $keys = [];

        foreach ($lines as $key => $value) {
            $path = $prefix.$key;
            is_array($value) ? array_push($keys, ...analyticsLanguageKeys($value, $path.'.')) : $keys[] = $path;
        }

        sort($keys);

        return $keys;
    }
}

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    Carbon::setTestNow('2026-11-22 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('has the same analytics translation keys in English and Polish', function (): void {
    $dir = dirname(__DIR__, 3).'/resources/lang';
    $english = require $dir.'/en/analytics.php';
    $polish = require $dir.'/pl/analytics.php';

    expect(analyticsLanguageKeys($polish))->toBe(analyticsLanguageKeys($english))
        ->and(analyticsLanguageKeys($english))->not->toBeEmpty();
});

it('has no empty analytics translation values', function (string $locale): void {
    $lines = require dirname(__DIR__, 3).'/resources/lang/'.$locale.'/analytics.php';
    $empty = array_filter(
        analyticsLanguageKeys($lines),
        static fn (string $key): bool => trim((string) data_get($lines, $key)) === '',
    );

    expect($empty)->toBe([]);
})->with(['en', 'pl']);

it('keeps the placeholders of every English line in the Polish line', function (): void {
    $dir = dirname(__DIR__, 3).'/resources/lang';
    $english = require $dir.'/en/analytics.php';
    $polish = require $dir.'/pl/analytics.php';
    $mismatched = [];

    foreach (analyticsLanguageKeys($english) as $key) {
        preg_match_all('/:[a-z_]+/', (string) data_get($english, $key), $en);
        preg_match_all('/:[a-z_]+/', (string) data_get($polish, $key), $pl);
        sort($en[0]);
        sort($pl[0]);

        if ($en[0] !== $pl[0]) {
            $mismatched[] = $key;
        }
    }

    expect($mismatched)->toBe([]);
});

it('renders pages in Polish and in English without raw translation keys', function (string $locale, string $routeName): void {
    App::setLocale($locale);
    app()->instance(VideoCoreAnalyticsApi::class, new FakeVideoCoreAnalyticsApi);
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

    $html = $this->actingAs(VideoCoreFixtures::admin())->get(route($routeName))->assertOk()->getContent();

    expect($html)->not->toContain('videocore::analytics.')
        ->and($html)->toContain(__('videocore::analytics.nav.overview'));
})->with(['pl', 'en'])->with([
    'admin.videocore.analytics.index', 'admin.videocore.analytics.videos', 'admin.videocore.analytics.engagement',
    'admin.videocore.analytics.retention', 'admin.videocore.analytics.regions', 'admin.videocore.analytics.devices',
    'admin.videocore.analytics.sources', 'admin.videocore.analytics.dates', 'admin.videocore.analytics.bandwidth',
]);

it('translates the failure states and the summary notice in Polish', function (): void {
    App::setLocale('pl');
    app()->instance(VideoCoreAnalyticsApi::class, (new FakeVideoCoreAnalyticsApi)->withoutAbility());
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

    $this->actingAs(VideoCoreFixtures::admin())
        ->get(route('admin.videocore.analytics.videos'))
        ->assertOk()
        ->assertSee(__('videocore::analytics.failure.ability_missing'))
        ->assertDontSee('videocore::analytics.');
});
