<?php

declare(strict_types=1);

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Sleep::fake();
});

it('retries a GET answered 503 without Retry-After once after a short fixed delay', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(Fixtures::error(Reason::Maintenance), 503)
        ->push(Fixtures::fixture('video'), 200),
    ]);

    expect(app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID)->id)->toBe(Fixtures::VIDEO_ID);
    Http::assertSentCount(2);
    Sleep::assertSlept(fn ($duration): bool => $duration->totalSeconds === 1.0, 1);
});

it('gives up after the second 503 without Retry-After', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::Maintenance), 503)]);

    expect(fn () => app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID))->toThrow(VideoCoreApiException::class);
    Http::assertSentCount(2);
});

it('never retries a write answered 503', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::Maintenance), 503)]);
    expect(fn () => app(VideoCoreApi::class)->archiveVideo(Fixtures::VIDEO_ID))->toThrow(VideoCoreApiException::class);
    Http::assertSentCount(1);
});

it('never retries a 429 without Retry-After', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::RateLimited), 429)]);
    expect(fn () => app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID))->toThrow(VideoCoreApiException::class);
    Http::assertSentCount(1);
});

it('refuses a plain-http base URL outside local and testing so the key is never sent', function (): void {
    config(['videocore.url' => 'http://videocore.example']);
    app()->detectEnvironment(fn (): string => 'production');
    Http::fake();

    expect(fn () => app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID))->toThrow(VideoCoreNotConfigured::class);
    Http::assertNothingSent();
});

it('accepts an https base URL in production', function (): void {
    config(['videocore.url' => 'https://videocore.example']);
    app()->detectEnvironment(fn (): string => 'production');
    Http::fake(['*' => Http::response(Fixtures::fixture('video'), 200)]);
    expect(app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID)->id)->toBe(Fixtures::VIDEO_ID);
});

it('scrubs the key from an error message before truncating it', function (): void {
    $key = Fixtures::apiKey('a');
    $message = str_repeat('x', 490).$key;
    Http::fake(['*' => Http::response(Fixtures::error(Reason::ServerError, $message), 500)]);

    try {
        app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID);
    } catch (VideoCoreApiException $exception) {
        expect($exception->getMessage())->not->toContain(substr($key, 0, 8));

        return;
    }

    throw new RuntimeException('Expected an exception.');
});
