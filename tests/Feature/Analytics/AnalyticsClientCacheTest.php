<?php

declare(strict_types=1);

use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Tests\Feature\Analytics\AnalyticsApiFixtures as Api;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Cache::flush();
    config(['videocore.cache.analytics_seconds' => 300]);
});

function analyticsCached(): VideoCoreAnalyticsApi
{
    return resolve(VideoCoreAnalyticsApi::class);
}

it('serves a second identical call from the cache', function (): void {
    Api::answer(Api::fixture('overview'));

    $first = analyticsCached()->overview(new AnalyticsQuery);
    $second = analyticsCached()->overview(new AnalyticsQuery);

    expect(Api::requestCount())->toBe(1)->and($second)->toEqual($first);
});

it('caches every endpoint, dimensions apart from each other', function (): void {
    Http::fake(function (Request $request) {
        return Http::response(match (true) {
            str_contains($request->url(), '/dimensions/') => Api::fixture('dimension-source'),
            str_contains($request->url(), '/videos') => Api::fixture('videos'),
            default => Api::fixture('dates'),
        }, 200);
    });

    foreach ([Dimension::Country, Dimension::Device, Dimension::Source] as $dimension) {
        analyticsCached()->dimension($dimension, new AnalyticsQuery);
        analyticsCached()->dimension($dimension, new AnalyticsQuery);
    }
    analyticsCached()->videos(new AnalyticsQuery);
    analyticsCached()->videos(new AnalyticsQuery);

    expect(Api::requestCount())->toBe(4);
});

it('caches different queries separately', function (): void {
    Api::answer(Api::fixture('videos'));

    analyticsCached()->videos(new AnalyticsQuery);
    analyticsCached()->videos(new AnalyticsQuery(range: '7d'));
    analyticsCached()->videos(new AnalyticsQuery(page: 2));
    analyticsCached()->videos(new AnalyticsQuery(videoId: Api::VIDEO_ID));
    expect(Api::requestCount())->toBe(4);

    analyticsCached()->videos(new AnalyticsQuery(range: '7d'));
    analyticsCached()->videos(new AnalyticsQuery(page: 2));
    expect(Api::requestCount())->toBe(4);
});

it('keeps the cache of two credentials apart', function (): void {
    Http::fake(function (Request $request) {
        $views = $request->hasHeader('Authorization', 'Bearer '.Fixtures::apiKey('a')) ? 111 : 222;
        $body = Api::fixture('overview');
        $body['current']['views'] = $views;

        return Http::response($body, 200);
    });

    Fixtures::configure('a');
    $a = analyticsCached()->overview(new AnalyticsQuery);
    Fixtures::configure('b');
    $b = analyticsCached()->overview(new AnalyticsQuery);

    expect($a->current->views)->toBe(111)->and($b->current->views)->toBe(222)->and(Api::requestCount())->toBe(2);

    Fixtures::configure('a');
    expect(analyticsCached()->overview(new AnalyticsQuery)->current->views)->toBe(111)->and(Api::requestCount())->toBe(2);
});

it('lets refresh skip the read and rewrite the entry', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(array_replace_recursive(Api::fixture('overview'), ['current' => ['views' => 1]]), 200)
        ->push(array_replace_recursive(Api::fixture('overview'), ['current' => ['views' => 2]]), 200),
    ]);

    expect(analyticsCached()->overview(new AnalyticsQuery)->current->views)->toBe(1)
        ->and(analyticsCached()->overview((new AnalyticsQuery)->withRefresh())->current->views)->toBe(2)
        ->and(Api::requestCount())->toBe(2)
        ->and(analyticsCached()->overview(new AnalyticsQuery)->current->views)->toBe(2)
        ->and(Api::requestCount())->toBe(2);
});

it('does not cache a failure', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(Fixtures::error(Reason::AccountUsageUnavailable), 503, ['Retry-After' => '30'])
        ->push(Api::fixture('overview'), 200),
    ]);

    expect(fn () => analyticsCached()->overview(new AnalyticsQuery))->toThrow(VideoCoreApiException::class);
    expect(analyticsCached()->overview(new AnalyticsQuery)->current->views)->toBe(420)
        ->and(Api::requestCount())->toBe(2);
});

it('does not cache an answer that does not map', function (): void {
    Http::fake(['*' => Http::sequence()->push(['unexpected' => true], 200)->push(Api::fixture('overview'), 200)]);

    expect(fn () => analyticsCached()->overview(new AnalyticsQuery))->toThrow(VideoCoreApiException::class);
    analyticsCached()->overview(new AnalyticsQuery);

    expect(Api::requestCount())->toBe(2);
});

it('does not cache when the lifetime is zero', function (): void {
    config(['videocore.cache.analytics_seconds' => 0]);
    Api::answer(Api::fixture('overview'));

    analyticsCached()->overview(new AnalyticsQuery);
    analyticsCached()->overview(new AnalyticsQuery);

    expect(Api::requestCount())->toBe(2);
});

it('drops a corrupt cached entry and asks the server again', function (): void {
    Api::answer(Api::fixture('overview'));
    analyticsCached()->overview(new AnalyticsQuery);
    expect(Api::requestCount())->toBe(1);

    $key = (new ReflectionClass(Cache::getStore()))->getProperty('storage');
    /** @var array<string, array{value: mixed, expiration: float}> $storage */
    $storage = $key->getValue(Cache::getStore());
    $cacheKey = collect(array_keys($storage))->first(fn (string $k): bool => str_contains($k, 'videocore:analytics:'));
    expect($cacheKey)->not->toBeNull();

    Cache::put($cacheKey, ['garbage' => true], 300);

    $overview = analyticsCached()->overview(new AnalyticsQuery);

    expect($overview->current->views)->toBe(420)->and(Api::requestCount())->toBe(2);

    analyticsCached()->overview(new AnalyticsQuery);
    expect(Api::requestCount())->toBe(2);
});

it('keeps the API key out of the cache key', function (): void {
    Api::answer(Api::fixture('overview'));
    analyticsCached()->overview(new AnalyticsQuery);

    $storage = (new ReflectionClass(Cache::getStore()))->getProperty('storage')->getValue(Cache::getStore());
    $keys = json_encode(array_keys($storage));

    expect($keys)->toContain('videocore:analytics:')->and($keys)->not->toContain(Fixtures::apiKey());
});

it('does not cache a locally refused query', function (): void {
    Http::fake();

    expect(fn () => analyticsCached()->bandwidth(new AnalyticsQuery(videoId: Api::VIDEO_ID)))->toThrow(VideoCoreApiException::class);
    Http::assertNothingSent();
});
