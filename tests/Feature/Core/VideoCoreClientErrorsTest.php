<?php

declare(strict_types=1);

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Sleep::fake();
});

/**
 * @return VideoCoreApiException the exception the call threw
 */
function caughtApiException(Closure $call): VideoCoreApiException
{
    try {
        $call();
    } catch (VideoCoreApiException $exception) {
        return $exception;
    }

    throw new RuntimeException('Expected a VideoCoreApiException.');
}

it('maps each error class to a VideoCoreApiException with status and reason', function (int $status, string $reason): void {
    Http::fake(['*' => Http::response(
        Fixtures::error($reason, 'Message for '.$reason),
        $status,
        ['X-Request-Id' => 'req-123'],
    )]);

    $exception = caughtApiException(fn () => app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID));

    expect($exception->status)->toBe($status)
        ->and($exception->reason)->toBe($reason)
        ->and($exception->getMessage())->toBe('Message for '.$reason)
        ->and($exception->requestId)->toBe('req-123')
        ->and($exception->is($reason))->toBeTrue()
        ->and($exception->errors)->toBe([])
        ->and($exception)->toBeInstanceOf(VideoCoreException::class);
})->with([
    'key missing' => [401, Reason::ApiKeyMissing],
    'key invalid' => [401, Reason::ApiKeyInvalid],
    'key revoked' => [401, Reason::ApiKeyRevoked],
    'key expired' => [401, Reason::ApiKeyExpired],
    'account suspended' => [403, Reason::AccountSuspended],
    'ability missing' => [403, Reason::AbilityMissing],
    'video not found' => [404, Reason::VideoNotFound],
    'already archived' => [409, Reason::AlreadyArchived],
    'already deleted' => [409, Reason::AlreadyDeleted],
    'video not failed' => [409, Reason::VideoNotFailed],
    'no source' => [409, Reason::NoSource],
    'server error' => [500, Reason::ServerError],
    'unknown future reason' => [418, 'a_reason_from_the_future'],
]);

it('tells a rejected key from other errors', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::ApiKeyRevoked), 401)]);

    $exception = caughtApiException(fn () => app(VideoCoreApi::class)->account());

    expect($exception->isKeyRejected())->toBeTrue()->and($exception->isRateLimited())->toBeFalse();
});

it('carries the field errors of a 422', function (): void {
    Http::fake(['*' => Http::response(Fixtures::fixture('error-validation'), 422)]);

    $exception = caughtApiException(fn () => app(VideoCoreApi::class)->updateVideo(Fixtures::VIDEO_ID, ['embed' => ['width' => 10]]));

    expect($exception->status)->toBe(422)
        ->and($exception->reason)->toBe(Reason::ValidationFailed)
        ->and($exception->errors)->toBe(['embed.width' => ['Width must be at least 160px.']]);
});

it('carries the action link of an error', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::BillingInactive, 'No subscription.', [
        'action' => ['label' => 'Open billing', 'url' => 'https://app.videocore.example/billing'],
    ]), 403)]);

    $exception = caughtApiException(fn () => app(VideoCoreApi::class)->createUploadTicket('https://admin.shop.example'));

    expect($exception->actionLabel)->toBe('Open billing')->and($exception->actionUrl)->toBe('https://app.videocore.example/billing');
});

it('reads Retry-After seconds from a 429 and does not wait for a long one', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::RateLimited), 429, ['Retry-After' => '30'])]);

    $exception = caughtApiException(fn () => app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID));

    expect($exception->isRateLimited())->toBeTrue()->and($exception->retryAfterSeconds)->toBe(30);
    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('retries a GET once after a short Retry-After on a 429', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(Fixtures::error(Reason::RateLimited), 429, ['Retry-After' => '1'])
        ->push(Fixtures::fixture('video'), 200),
    ]);

    $video = app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID);

    expect($video->id)->toBe(Fixtures::VIDEO_ID);
    Http::assertSentCount(2);
    Sleep::assertSlept(fn ($duration): bool => $duration->totalSeconds === 1.0, 1);
});

it('never retries a POST after a 429', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::RateLimited), 429, ['Retry-After' => '1'])]);

    caughtApiException(fn () => app(VideoCoreApi::class)->archiveVideo(Fixtures::VIDEO_ID));

    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('turns an answer that is not the contract error body into unrecognised_response', function (): void {
    Http::fake(['*' => Http::response('<html>Bad gateway</html>', 502)]);

    $exception = caughtApiException(fn () => app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID));

    expect($exception->status)->toBe(502)->and($exception->reason)->toBe(Reason::UnrecognisedResponse);
});

it('turns a 2xx answer that is not JSON into unrecognised_response', function (): void {
    Http::fake(['*' => Http::response('<html>Welcome</html>', 200)]);

    $exception = caughtApiException(fn () => app(VideoCoreApi::class)->account());

    expect($exception->reason)->toBe(Reason::UnrecognisedResponse);
});

it('does not follow redirects, so the key never travels to another host', function (): void {
    Http::fake(['*' => Http::response('', 301, ['Location' => 'https://evil.example/api/v1/account'])]);

    $exception = caughtApiException(fn () => app(VideoCoreApi::class)->account());

    expect($exception->status)->toBe(301);
    Http::assertSentCount(1);
});

it('raises VideoCoreUnavailable on a timeout or connection failure', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

    expect(fn () => app(VideoCoreApi::class)->archiveVideo(Fixtures::VIDEO_ID))->toThrow(VideoCoreUnavailable::class, 'timed out');
});

it('retries a GET exactly once after a connection failure', function (): void {
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        $attempts++;

        return $attempts === 1
            ? throw new ConnectionException('cURL error 6: Could not resolve host')
            : Http::response(Fixtures::fixture('video'), 200);
    });

    $video = app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID);

    expect($video->id)->toBe(Fixtures::VIDEO_ID)->and($attempts)->toBe(2);
});

it('gives up after the second connection failure of a GET', function (): void {
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('cURL error 7: Failed to connect');
    });

    expect(fn () => app(VideoCoreApi::class)->account())->toThrow(VideoCoreUnavailable::class);
    expect($attempts)->toBe(2);
});

it('never retries a write after a connection failure', function (string $call): void {
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('cURL error 28: Operation timed out');
    });

    expect(fn () => match ($call) {
        'post' => app(VideoCoreApi::class)->archiveVideo(Fixtures::VIDEO_ID),
        'patch' => app(VideoCoreApi::class)->updateVideo(Fixtures::VIDEO_ID, ['title' => 'x']),
        'delete' => app(VideoCoreApi::class)->deleteVideo(Fixtures::VIDEO_ID),
    })->toThrow(VideoCoreUnavailable::class);
    expect($attempts)->toBe(1);
})->with(['post', 'patch', 'delete']);

it('raises VideoCoreNotConfigured before any request when the URL or key is missing', function (string $setting): void {
    config(['videocore.'.$setting => null]);
    Http::fake();

    try {
        app(VideoCoreApi::class)->account();
        $this->fail('expected an exception');
    } catch (VideoCoreNotConfigured $exception) {
        expect($exception->missing)->toBe([$setting]);
    }

    Http::assertNothingSent();
})->with(['url', 'api_key']);

it('never puts the API key in an exception, a log line or the rendered message', function (): void {
    $key = Fixtures::apiKey();
    Log::spy();

    Http::fake(function (Request $request) use ($key) {
        return match (true) {
            str_contains($request->url(), '/account') => throw new ConnectionException('cURL error 60 while sending '.$key),
            default => Http::response(Fixtures::error(Reason::ApiKeyInvalid, 'Key '.$key.' is invalid', [
                'action' => ['label' => 'Fix '.$key, 'url' => 'https://app.videocore.example/keys?k='.$key],
            ]), 401),
        };
    });

    $unavailable = null;

    try {
        app(VideoCoreApi::class)->account();
    } catch (VideoCoreUnavailable $exception) {
        $unavailable = $exception;
    }

    $apiError = caughtApiException(fn () => app(VideoCoreApi::class)->getVideo(Fixtures::VIDEO_ID));

    expect($unavailable)->toBeInstanceOf(VideoCoreUnavailable::class);

    foreach ([$unavailable, $apiError] as $exception) {
        expect($exception->getMessage())->not->toContain($key)
            ->and((string) $exception)->not->toContain($key);
    }

    expect($apiError->actionLabel)->not->toContain($key)
        ->and($apiError->actionUrl)->not->toContain($key);
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('info');
});
