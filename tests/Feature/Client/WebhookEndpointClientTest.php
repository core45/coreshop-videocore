<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Data\WebhookSecret;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

const WHC_ENDPOINT_ID = '0193a1c4-5b2e-7c4d-9e8f-0a1b2c3d4e5f';
const WHC_SECRET = 'vcwh_3f9a0c1e7b2d4a6f8e0c1b3d5f7a9c2e4b6d8f0a1c3e5b7d';

beforeEach(function (): void {
    Fixtures::configure();
    Http::preventStrayRequests();
    Sleep::fake();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function whcEndpointJson(array $overrides = []): array
{
    return array_replace([
        'id' => WHC_ENDPOINT_ID,
        'url' => 'https://shop.example/videocore/webhook',
        'events' => ['video.failed', 'video.ready'],
        'active' => true,
        'disabled_at' => null,
        'disabled_reason' => null,
        'consecutive_failures' => 0,
        'secret_hint' => 'vcwh_3f9a...',
        'secret_rotated_at' => null,
        'created_at' => '2026-11-22T14:03:09Z',
        'updated_at' => '2026-11-22T14:03:09Z',
    ], $overrides);
}

function whcApi(): VideoCoreApi
{
    return app(VideoCoreApi::class);
}

function whcAssertRequest(string $method, string $path, ?Closure $extra = null): void
{
    Http::assertSent(fn (Request $request): bool => $request->method() === $method
        && $request->url() === Fixtures::URL.'/api/v1'.$path
        && $request->hasHeader('Authorization', 'Bearer '.Fixtures::apiKey())
        && ($extra === null || $extra($request)));
}

it('lists the endpoints', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints' => Http::response(['data' => [whcEndpointJson(), whcEndpointJson(['id' => '0193a1c4-5b2e-7c4d-9e8f-0a1b2c3d4e60', 'active' => false, 'disabled_at' => '2026-11-22T15:00:00Z', 'disabled_reason' => 'secret_unreadable'])]])]);

    $endpoints = whcApi()->listWebhookEndpoints();

    expect($endpoints)->toHaveCount(2)
        ->and($endpoints[0])->toBeInstanceOf(WebhookEndpoint::class)
        ->and($endpoints[0]->events)->toBe(['video.failed', 'video.ready'])
        ->and($endpoints[0]->secretHint)->toBe('vcwh_3f9a...')
        ->and($endpoints[0]->createdAt)->toEqual(CarbonImmutable::parse('2026-11-22T14:03:09Z'))
        ->and($endpoints[1]->active)->toBeFalse()
        ->and($endpoints[1]->disabledReason)->toBe('secret_unreadable');
    whcAssertRequest('GET', '/webhook-endpoints');
});

it('creates an endpoint and keeps the secret out of dumps', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints' => Http::response(whcEndpointJson() + ['secret' => WHC_SECRET], 201)]);

    $created = whcApi()->createWebhookEndpoint('https://shop.example/videocore/webhook', ['video.ready', 'video.failed']);

    expect($created->endpoint->id)->toBe(WHC_ENDPOINT_ID)
        ->and($created->secret)->toBeInstanceOf(WebhookSecret::class)
        ->and($created->secret->reveal())->toBe(WHC_SECRET)
        ->and((string) $created->secret)->toBe('[redacted]')
        ->and(print_r($created, true))->not->toContain(WHC_SECRET)
        ->and(json_encode($created))->not->toContain(WHC_SECRET);

    ob_start();
    var_dump($created->secret);
    expect(ob_get_clean())->not->toContain(WHC_SECRET);

    whcAssertRequest('POST', '/webhook-endpoints', fn (Request $request): bool => $request->data() === [
        'url' => 'https://shop.example/videocore/webhook',
        'events' => ['video.ready', 'video.failed'],
    ]);
});

it('refuses to serialize a secret', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints' => Http::response(whcEndpointJson() + ['secret' => WHC_SECRET], 201)]);

    $created = whcApi()->createWebhookEndpoint('https://shop.example/videocore/webhook', ['video.ready']);

    expect(fn () => serialize($created->secret))->toThrow(LogicException::class);
});

it('gets one endpoint with an encoded id and no secret', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints/*' => Http::response(whcEndpointJson())]);

    $endpoint = whcApi()->getWebhookEndpoint(WHC_ENDPOINT_ID);

    expect($endpoint->id)->toBe(WHC_ENDPOINT_ID);
    whcAssertRequest('GET', '/webhook-endpoints/'.WHC_ENDPOINT_ID);
});

it('sends only the changed fields when updating', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints/*' => Http::response(whcEndpointJson(['url' => 'https://new.example/hook']))]);

    $endpoint = whcApi()->updateWebhookEndpoint(WHC_ENDPOINT_ID, url: 'https://new.example/hook');

    expect($endpoint->url)->toBe('https://new.example/hook');
    whcAssertRequest('PATCH', '/webhook-endpoints/'.WHC_ENDPOINT_ID, fn (Request $request): bool => $request->data() === ['url' => 'https://new.example/hook']);
});

it('reactivates with active true and replaces events', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints/*' => Http::response(whcEndpointJson())]);

    whcApi()->updateWebhookEndpoint(WHC_ENDPOINT_ID, events: ['video.ready'], reactivate: true);

    whcAssertRequest('PATCH', '/webhook-endpoints/'.WHC_ENDPOINT_ID, fn (Request $request): bool => $request->data() === ['events' => ['video.ready'], 'active' => true]);
});

it('refuses an empty update before any request', function (): void {
    expect(fn () => whcApi()->updateWebhookEndpoint(WHC_ENDPOINT_ID))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
});

it('deletes an endpoint', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints/*' => Http::response(null, 204)]);

    whcApi()->deleteWebhookEndpoint(WHC_ENDPOINT_ID);

    whcAssertRequest('DELETE', '/webhook-endpoints/'.WHC_ENDPOINT_ID);
});

it('rotates the secret and returns the new one', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints/*' => Http::response(whcEndpointJson(['secret_rotated_at' => '2026-11-22T16:00:00Z', 'secret_hint' => 'vcwh_aaaa...']) + ['secret' => WHC_SECRET])]);

    $rotated = whcApi()->rotateWebhookSecret(WHC_ENDPOINT_ID);

    expect($rotated->secret->reveal())->toBe(WHC_SECRET)
        ->and($rotated->endpoint->secretRotatedAt)->not->toBeNull();
    whcAssertRequest('POST', '/webhook-endpoints/'.WHC_ENDPOINT_ID.'/rotate-secret', fn (Request $request): bool => $request->body() === '' || $request->body() === '[]');
});

it('queues a test event', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints/*' => Http::response(['event_id' => 'evt_01jd0x5m3c8q2v7r9t4w6y8z0a', 'event_type' => 'webhook.test', 'created_at' => '2026-11-22T14:03:09Z'], 202)]);

    $event = whcApi()->sendWebhookTest(WHC_ENDPOINT_ID);

    expect($event->eventId)->toBe('evt_01jd0x5m3c8q2v7r9t4w6y8z0a')->and($event->eventType)->toBe('webhook.test');
    whcAssertRequest('POST', '/webhook-endpoints/'.WHC_ENDPOINT_ID.'/test');
});

it('reads one page of deliveries and passes the cursor and limit through', function (): void {
    Http::fake([Fixtures::URL.'/api/v1/webhook-endpoints/*' => Http::response([
        'data' => [[
            'id' => '0193a1c5-0f00-7a11-8b22-334455667788',
            'event_id' => 'evt_01jd0x5m3c8q2v7r9t4w6y8z0a',
            'event_type' => 'video.ready',
            'status' => 'failed',
            'attempts' => 3,
            'last_status_code' => null,
            'last_error_class' => 'timeout',
            'last_duration_ms' => null,
            'last_attempt_at' => '2026-11-22T14:03:10Z',
            'next_attempt_at' => null,
            'succeeded_at' => null,
            'created_at' => '2026-11-22T14:03:09Z',
            'updated_at' => '2026-11-22T14:03:10Z',
        ]],
        'next_cursor' => 'abc',
    ])]);

    $page = whcApi()->listWebhookDeliveries(WHC_ENDPOINT_ID, 'prev', 25);

    expect($page->deliveries)->toHaveCount(1)
        ->and($page->deliveries[0]->lastErrorClass)->toBe('timeout')
        ->and($page->deliveries[0]->lastStatusCode)->toBeNull()
        ->and($page->deliveries[0]->succeededAt)->toBeNull()
        ->and($page->nextCursor)->toBe('abc');
    whcAssertRequest('GET', '/webhook-endpoints/'.WHC_ENDPOINT_ID.'/deliveries?cursor=prev&limit=25');
});

it('maps each refusal to its reason', function (string $method, array $arguments, int $status, string $reason): void {
    Http::fake(['*' => Http::response(Fixtures::error($reason), $status)]);

    try {
        whcApi()->{$method}(...$arguments);
        $thrown = null;
    } catch (VideoCoreApiException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->toBeInstanceOf(VideoCoreApiException::class)
        ->and($thrown->reason)->toBe($reason)
        ->and($thrown->status)->toBe($status);
})->with([
    'not found' => ['getWebhookEndpoint', [WHC_ENDPOINT_ID], 404, Reason::WebhookEndpointNotFound],
    'limit reached' => ['createWebhookEndpoint', ['https://shop.example/h', ['video.ready']], 409, Reason::WebhookEndpointLimitReached],
    'inactive' => ['sendWebhookTest', [WHC_ENDPOINT_ID], 409, Reason::WebhookEndpointInactive],
    'url not https' => ['createWebhookEndpoint', ['http://shop.example/h', ['video.ready']], 422, Reason::WebhookUrlNotHttps],
    'url not public' => ['createWebhookEndpoint', ['https://localhost/h', ['video.ready']], 422, Reason::WebhookUrlNotPublic],
    'ability missing' => ['listWebhookEndpoints', [], 403, Reason::AbilityMissing],
    'invalid cursor' => ['listWebhookDeliveries', [WHC_ENDPOINT_ID, 'bad'], 422, Reason::InvalidCursor],
]);

it('maps the action rate limit with its Retry-After and does not retry a POST', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::WebhookActionRateLimited), 429, ['Retry-After' => '30'])]);

    try {
        whcApi()->sendWebhookTest(WHC_ENDPOINT_ID);
        $thrown = null;
    } catch (VideoCoreApiException $exception) {
        $thrown = $exception;
    }

    expect($thrown?->reason)->toBe(Reason::WebhookActionRateLimited)
        ->and($thrown->retryAfterSeconds)->toBe(30)
        ->and($thrown->isRateLimited())->toBeTrue();
    Http::assertSentCount(1);
});

it('maps a failed reactivation rate limit on PATCH without retrying', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::WebhookActionRateLimited), 429, ['Retry-After' => '1'])]);

    expect(fn () => whcApi()->updateWebhookEndpoint(WHC_ENDPOINT_ID, reactivate: true))->toThrow(VideoCoreApiException::class);
    Http::assertSentCount(1);
});

it('reports an unreachable server as unavailable', function (): void {
    Http::fake(fn () => throw new ConnectionException('boom'));

    expect(fn () => whcApi()->listWebhookEndpoints())->toThrow(VideoCoreUnavailable::class);
});

it('turns a body without the secret into an unrecognised response that never repeats the body', function (): void {
    Http::fake(['*' => Http::response(whcEndpointJson(), 201)]);

    try {
        whcApi()->createWebhookEndpoint('https://shop.example/h', ['video.ready']);
        $thrown = null;
    } catch (VideoCoreApiException $exception) {
        $thrown = $exception;
    }

    expect($thrown?->reason)->toBe(Reason::UnrecognisedResponse);
});

it('never puts the secret into an error message of a refused write', function (): void {
    Http::fake(['*' => Http::response(Fixtures::error(Reason::ValidationFailed, 'Bad '.WHC_SECRET), 422)]);

    try {
        whcApi()->rotateWebhookSecret(WHC_ENDPOINT_ID);
        $thrown = null;
    } catch (VideoCoreApiException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->not->toBeNull()
        ->and($thrown->reason)->toBe(Reason::ValidationFailed)
        ->and($thrown->getMessage())->not->toContain(WHC_SECRET)
        ->and($thrown->getMessage())->toContain('[redacted]');
});
