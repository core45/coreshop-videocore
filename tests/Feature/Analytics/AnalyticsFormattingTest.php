<?php

declare(strict_types=1);

use Carbon\Carbon;
use Core45\VideoCore\Analytics\Format;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

if (! function_exists('analyticsFormattingGet')) {
    /**
     * @param  array<string, mixed>  $query
     */
    function analyticsFormattingGet(FakeVideoCoreAnalyticsApi $fake, string $routeName, array $query = []): TestResponse
    {
        app()->instance(VideoCoreAnalyticsApi::class, $fake);
        app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

        return test()->actingAs(VideoCoreFixtures::admin())->get(route($routeName, $query));
    }
}

if (! function_exists('analyticsFormattingChangeText')) {
    /**
     * The fixed part of the change line, in the active locale.
     */
    function analyticsFormattingChangeText(): string
    {
        return trim(__('videocore::analytics.tiles.change', ['change' => '']));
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

it('formats numbers the European way', function (): void {
    expect(Format::integer(1234567))->toBe('1 234 567')
        ->and(Format::integer(0))->toBe('0')
        ->and(Format::percent(12.5))->toBe('12,50 %')
        ->and(Format::percent(null))->toBeNull()
        ->and(Format::decimal(1234.5))->toBe('1 234,50')
        ->and(Format::decimal(null))->toBeNull();
});

it('formats durations in hours and minutes', function (): void {
    expect(Format::duration(0))->toBe('0 min')
        ->and(Format::duration(45))->toBe('< 1 min')
        ->and(Format::duration(35 * 60))->toBe('35 min')
        ->and(Format::duration(2 * 3600 + 5 * 60))->toBe('2 h 05 min');
});

it('formats a change as a signed percent and is null without a base', function (): void {
    expect(Format::change(1125, 1000))->toBe('+12,5 %')
        ->and(Format::change(970, 1000))->toBe('-3,0 %')
        ->and(Format::change(5, 0))->toBeNull();
});

it('shows a missing figure as a dash with an explanatory title and never as 0', function (): void {
    $html = view('videocore::admin.analytics.partials.figure', ['value' => null, 'type' => 'int', 'reason' => 'unique_viewers'])->render();

    expect($html)->toContain('<abbr title="'.__('videocore::analytics.missing.unique_viewers').'">&mdash;</abbr>')
        ->and(trim(strip_tags($html)))->not->toBe('0');

    $zero = view('videocore::admin.analytics.partials.figure', ['value' => 0, 'type' => 'int'])->render();

    expect(trim($zero))->toBe('0');
});

it('renders figures with space thousands and comma decimals on a page', function (): void {
    $html = analyticsFormattingGet(new FakeVideoCoreAnalyticsApi, 'admin.videocore.analytics.videos')->assertOk()->getContent();

    expect($html)->toMatch('/\d \d{3}|\d,\d{2} %/');
});

it('shows the previous-period change only when the metric is comparable', function (): void {
    $comparable = analyticsFormattingGet(new FakeVideoCoreAnalyticsApi, 'admin.videocore.analytics.index')->assertOk()->getContent();

    expect($comparable)->toContain(analyticsFormattingChangeText());

    $hidden = analyticsFormattingGet(
        (new FakeVideoCoreAnalyticsApi)->withViewsComparable(false)->withUniqueViewersComparable(false),
        'admin.videocore.analytics.index',
    )->assertOk()->getContent();

    expect($hidden)->not->toContain(analyticsFormattingChangeText());
});

it('hides only the unique viewers change when just that flag is false', function (): void {
    $text = analyticsFormattingChangeText();
    $all = analyticsFormattingGet(new FakeVideoCoreAnalyticsApi, 'admin.videocore.analytics.index')->assertOk()->getContent();
    $withoutUnique = analyticsFormattingGet(
        (new FakeVideoCoreAnalyticsApi)->withUniqueViewersComparable(false),
        'admin.videocore.analytics.index',
    )->assertOk()->getContent();

    expect(substr_count($withoutUnique, $text))->toBe(substr_count($all, $text) - 1)
        ->and(substr_count($withoutUnique, $text))->toBeGreaterThan(0);
});

it('keeps the filters in the paging links', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;
    $html = analyticsFormattingGet($fake, 'admin.videocore.analytics.regions', ['range' => '90d', 'per_page' => 1, 'video_id' => $fake->videoIds()[0]])
        ->assertOk()->getContent();

    expect($html)->toContain('range=90d')
        ->and($html)->toContain('per_page=1')
        ->and($html)->toContain('video_id='.$fake->videoIds()[0])
        ->and($html)->toContain('page=2');
});

it('shows an empty table with the true total on a page beyond the last', function (): void {
    $fake = new FakeVideoCoreAnalyticsApi;
    $response = analyticsFormattingGet($fake, 'admin.videocore.analytics.videos', ['page' => 99])->assertOk();

    $response->assertSee(__('videocore::analytics.empty'));
    expect($response->getContent())->toContain(Format::integer(count($fake->videoIds())).' ');
    $response->assertSee(__('videocore::analytics.pager.summary', ['page' => '99', 'pages' => '1', 'total' => Format::integer(count($fake->videoIds()))]), false);
});
