<?php

declare(strict_types=1);

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Cache::flush();
});

/**
 * Counts GET /account requests.
 */
function accountRequestCount(): int
{
    return Http::recorded(fn (Request $request): bool => $request->method() === 'GET' && str_ends_with($request->url(), '/api/v1/account'))->count();
}

it('serves GET /account from the cache for the configured seconds', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200)]);

    $first = app(VideoCoreApi::class)->account();
    $second = app(VideoCoreApi::class)->account();

    expect(accountRequestCount())->toBe(1)->and($second)->toEqual($first);
});

it('does not cache when the lifetime is zero', function (): void {
    config(['videocore.cache.account_seconds' => 0]);
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200)]);

    app(VideoCoreApi::class)->account();
    app(VideoCoreApi::class)->account();

    expect(accountRequestCount())->toBe(2);
});

it('never caches a failure', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(Fixtures::error(Reason::AccountUsageUnavailable), 503, ['Retry-After' => '30'])
        ->push(Fixtures::fixture('account'), 200),
    ]);

    expect(fn () => app(VideoCoreApi::class)->account())->toThrow(VideoCoreApiException::class);
    expect(app(VideoCoreApi::class)->account()->accountName)->toBe('Example Shop');
    expect(accountRequestCount())->toBe(2);
});

it('keeps the cache of two credentials apart', function (): void {
    Http::fake(function (Request $request) {
        $name = $request->hasHeader('Authorization', 'Bearer '.Fixtures::apiKey('a')) ? 'Account A' : 'Account B';

        return Http::response(array_replace_recursive(Fixtures::fixture('account'), ['account' => ['name' => $name]]), 200);
    });

    Fixtures::configure('a');
    $a = app(VideoCoreApi::class)->account();

    Fixtures::configure('b');
    $b = app(VideoCoreApi::class)->account();

    expect($a->accountName)->toBe('Account A')
        ->and($b->accountName)->toBe('Account B')
        ->and(accountRequestCount())->toBe(2);

    Fixtures::configure('a');
    expect(app(VideoCoreApi::class)->account()->accountName)->toBe('Account A')
        ->and(accountRequestCount())->toBe(2);
});

it('keeps the cache of two base URLs apart', function (): void {
    Http::fake(function (Request $request) {
        $name = str_contains($request->url(), 'other.example') ? 'Other' : 'Main';

        return Http::response(array_replace_recursive(Fixtures::fixture('account'), ['account' => ['name' => $name]]), 200);
    });

    expect(app(VideoCoreApi::class)->account()->accountName)->toBe('Main');

    config(['videocore.url' => 'https://other.example']);

    expect(app(VideoCoreApi::class)->account()->accountName)->toBe('Other');
});

it('does not put the API key in the cache key', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200)]);

    app(VideoCoreApi::class)->account();

    $stored = serialize(Cache::getStore()->getPrefix().json_encode(array_keys((fn (): array => $this->storage)->call(Cache::getStore()))));

    expect($stored)->not->toContain(Fixtures::apiKey())->and($stored)->toContain('videocore:account:');
});

it('forgetCache makes the next account() ask the server again', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200)]);

    app(VideoCoreApi::class)->account();
    app(VideoCoreApi::class)->forgetCache();
    app(VideoCoreApi::class)->account();

    expect(accountRequestCount())->toBe(2);
});

it('forgetCache is harmless when nothing is configured', function (): void {
    config(['videocore.url' => null, 'videocore.api_key' => null]);

    app(VideoCoreApi::class)->forgetCache();

    expect(true)->toBeTrue();
});

it('forgets the cached account after every successful write', function (string $call): void {
    Http::fake(function (Request $request) {
        return match (true) {
            str_ends_with($request->url(), '/api/v1/account') => Http::response(Fixtures::fixture('account'), 200),
            str_contains($request->url(), '/embed-rules/') => Http::response('', 204),
            str_contains($request->url(), '/embed-rules') => Http::response(Fixtures::fixture('embed-rule'), 201),
            str_ends_with($request->url(), '/upload-tickets') => Http::response(Fixtures::fixture('upload-ticket'), 201),
            default => Http::response(Fixtures::fixture('video'), 200),
        };
    });
    $api = app(VideoCoreApi::class);

    $api->account();
    expect(accountRequestCount())->toBe(1);

    match ($call) {
        'update' => $api->updateVideo(Fixtures::VIDEO_ID, ['title' => 'x']),
        'delete' => $api->deleteVideo(Fixtures::VIDEO_ID),
        'archive' => $api->archiveVideo(Fixtures::VIDEO_ID),
        'reprocess' => $api->reprocessVideo(Fixtures::VIDEO_ID),
        'add rule' => $api->addEmbedRule(Fixtures::VIDEO_ID, 'https://shop.example', PathMode::Off),
        'remove rule' => $api->removeEmbedRule(Fixtures::VIDEO_ID, Fixtures::RULE_ID),
        'ticket' => $api->createUploadTicket('https://admin.shop.example'),
    };

    $api->account();

    expect(accountRequestCount())->toBe(2);
})->with(['update', 'delete', 'archive', 'reprocess', 'add rule', 'remove rule', 'ticket']);

it('keeps the cache when a write fails', function (): void {
    Http::fake(function (Request $request) {
        return str_ends_with($request->url(), '/api/v1/account')
            ? Http::response(Fixtures::fixture('account'), 200)
            : Http::response(Fixtures::error(Reason::AlreadyArchived), 409);
    });
    $api = app(VideoCoreApi::class);

    $api->account();
    expect(fn () => $api->archiveVideo(Fixtures::VIDEO_ID))->toThrow(VideoCoreApiException::class);
    $api->account();

    expect(accountRequestCount())->toBe(1);
});
