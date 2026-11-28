<?php

declare(strict_types=1);

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Data\SubscribableWebhookEvents;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Testing\FakeVideoCoreApi;

const WHF_URL = 'https://shop.example/videocore/webhook';

function whfFake(): FakeVideoCoreApi
{
    return (new FakeVideoCoreApi)->grantWebhookManagement();
}

/**
 * @param  Closure(): mixed  $call
 */
function whfReason(Closure $call): ?string
{
    try {
        $call();
    } catch (VideoCoreApiException $exception) {
        return $exception->reason;
    }

    return null;
}

it('refuses every webhook call without the ability', function (): void {
    $fake = new FakeVideoCoreApi;

    expect(whfReason(fn () => $fake->listWebhookEndpoints()))->toBe(Reason::AbilityMissing)
        ->and(whfReason(fn () => $fake->createWebhookEndpoint(WHF_URL, ['video.ready'])))->toBe(Reason::AbilityMissing);
});

it('lists the subscribable events from the receiver enum without webhook.test', function (): void {
    expect(SubscribableWebhookEvents::all())->toBe([
        'quota.capacity_restored', 'quota.threshold_reached', 'video.archived', 'video.deleted', 'video.failed', 'video.ready',
    ]);
});

it('creates an endpoint, sorts its events and shows the secret only once', function (): void {
    $fake = whfFake();

    $created = $fake->createWebhookEndpoint(WHF_URL, ['video.ready', 'video.failed']);

    expect($created->endpoint->events)->toBe(['video.failed', 'video.ready'])
        ->and($created->endpoint->active)->toBeTrue()
        ->and($created->secret->reveal())->toMatch('/^vcwh_[0-9a-f]{48}$/')
        ->and($created->endpoint->secretHint)->toBe(substr($created->secret->reveal(), 0, 9).'...')
        ->and(print_r($fake->getWebhookEndpoint($created->endpoint->id), true))->not->toContain($created->secret->reveal())
        ->and(print_r($fake->listWebhookEndpoints(), true))->not->toContain($created->secret->reveal());
});

it('refuses urls that break the url rules', function (string $url, string $reason): void {
    expect(whfReason(fn () => whfFake()->createWebhookEndpoint($url, ['video.ready'])))->toBe($reason);
})->with([
    'http' => ['http://shop.example/hook', Reason::WebhookUrlNotHttps],
    'credentials' => ['https://user:pass@shop.example/hook', Reason::WebhookUrlUserinfo],
    'port' => ['https://shop.example:8443/hook', Reason::WebhookUrlPort],
    'localhost' => ['https://localhost/hook', Reason::WebhookUrlNotPublic],
    'subdomain of localhost' => ['https://shop.localhost/hook', Reason::WebhookUrlNotPublic],
    'private address' => ['https://10.0.0.5/hook', Reason::WebhookUrlNotPublic],
    'loopback v6' => ['https://[::1]/hook', Reason::WebhookUrlNotPublic],
    'no host' => ['https:///hook', Reason::WebhookUrlInvalid],
    'space' => ['https://shop.example/a b', Reason::WebhookUrlInvalid],
    'not absolute' => ['/hook', Reason::WebhookUrlInvalid],
    'decimal spelling of an address' => ['https://2130706433/hook', Reason::WebhookUrlInvalid],
    'hex spelling of an address' => ['https://0x7f.1/hook', Reason::WebhookUrlInvalid],
]);

it('refuses a url longer than 2048 characters with validation_failed on url, never webhook_url_invalid', function (): void {
    $fake = whfFake();
    $url = 'https://shop.example/'.str_repeat('a', 2048);

    try {
        $fake->createWebhookEndpoint($url, ['video.ready']);
        $thrown = null;
    } catch (VideoCoreApiException $exception) {
        $thrown = $exception;
    }

    expect($thrown?->reason)->toBe(Reason::ValidationFailed)
        ->and($thrown->errors)->toHaveKey('url')
        ->and($fake->webhookEndpoints())->toBe([]);
});

it('accepts a url of exactly 2048 characters', function (): void {
    $url = 'https://shop.example/'.str_repeat('a', 2048 - strlen('https://shop.example/'));

    expect(strlen($url))->toBe(2048)
        ->and(whfReason(fn () => whfFake()->createWebhookEndpoint($url, ['video.ready'])))->toBeNull();
});

it('answers webhook_url_not_public for a host that does not resolve, only when told so (the server never returns webhook_url_unresolvable)', function (): void {
    $fake = whfFake()->withUnresolvableWebhookHost('Gone.example');

    expect(whfReason(fn () => $fake->createWebhookEndpoint('https://gone.example/hook', ['video.ready'])))->toBe(Reason::WebhookUrlNotPublic)
        ->and(whfReason(fn () => $fake->createWebhookEndpoint('https://here.example/hook', ['video.ready'])))->toBeNull();
});

it('refuses unknown, test, duplicate and empty events with validation_failed', function (array $events): void {
    $fake = whfFake();

    try {
        $fake->createWebhookEndpoint(WHF_URL, $events);
        $thrown = null;
    } catch (VideoCoreApiException $exception) {
        $thrown = $exception;
    }

    expect($thrown?->reason)->toBe(Reason::ValidationFailed)
        ->and($thrown->errors)->not->toBe([])
        ->and($fake->webhookEndpoints())->toBe([]);
})->with([
    'unknown' => [['video.exploded']],
    'webhook.test' => [['webhook.test']],
    'duplicate' => [['video.ready', 'video.ready']],
    'empty' => [[]],
]);

it('enforces the endpoint limit of ten', function (): void {
    $fake = whfFake();

    foreach (range(1, 10) as $number) {
        $fake->createWebhookEndpoint('https://shop.example/hook-'.$number, ['video.ready']);
    }

    expect(whfReason(fn () => $fake->createWebhookEndpoint(WHF_URL, ['video.ready'])))->toBe(Reason::WebhookEndpointLimitReached);

    $fake->deleteWebhookEndpoint($fake->webhookEndpoints()[0]->id);

    expect(whfReason(fn () => $fake->createWebhookEndpoint(WHF_URL, ['video.ready'])))->toBeNull();
});

it('answers 404 for an unknown, a foreign and a non canonical id', function (): void {
    $fake = whfFake();
    $foreign = $fake->seedForeignWebhookEndpoint();
    $ids = [$foreign, '0193a1c4-5b2e-7c4d-9e8f-0a1b2c3d4e5f', '0193A1C4-5B2E-7C4D-9E8F-0A1B2C3D4E5F', 'nope'];

    foreach ($ids as $id) {
        expect(whfReason(fn () => $fake->getWebhookEndpoint($id)))->toBe(Reason::WebhookEndpointNotFound)
            ->and(whfReason(fn () => $fake->deleteWebhookEndpoint($id)))->toBe(Reason::WebhookEndpointNotFound)
            ->and(whfReason(fn () => $fake->rotateWebhookSecret($id)))->toBe(Reason::WebhookEndpointNotFound)
            ->and(whfReason(fn () => $fake->sendWebhookTest($id)))->toBe(Reason::WebhookEndpointNotFound)
            ->and(whfReason(fn () => $fake->listWebhookDeliveries($id)))->toBe(Reason::WebhookEndpointNotFound)
            ->and(whfReason(fn () => $fake->updateWebhookEndpoint($id, url: WHF_URL)))->toBe(Reason::WebhookEndpointNotFound);
    }
});

it('rotates the secret and returns a different one with a new hint', function (): void {
    $fake = whfFake();
    $created = $fake->createWebhookEndpoint(WHF_URL, ['video.ready']);

    $rotated = $fake->rotateWebhookSecret($created->endpoint->id);

    expect($rotated->secret->reveal())->not->toBe($created->secret->reveal())
        ->and($rotated->endpoint->secretRotatedAt)->not->toBeNull()
        ->and($fake->webhookSecretOf($created->endpoint->id))->toBe($rotated->secret->reveal())
        ->and($fake->getWebhookEndpoint($created->endpoint->id)->secretHint)->toBe($rotated->endpoint->secretHint);
});

it('refuses to test a disabled endpoint and reactivates it with a url re check', function (): void {
    $fake = whfFake();
    $disabled = $fake->seedWebhookEndpoint(['active' => false, 'consecutive_failures' => 15, 'disabled_reason' => 'url_refused']);

    expect(whfReason(fn () => $fake->sendWebhookTest($disabled->id)))->toBe(Reason::WebhookEndpointInactive);

    $reactivated = $fake->updateWebhookEndpoint($disabled->id, reactivate: true);

    expect($reactivated->active)->toBeTrue()
        ->and($reactivated->consecutiveFailures)->toBe(0)
        ->and($reactivated->disabledReason)->toBeNull()
        ->and($fake->sendWebhookTest($disabled->id)->eventType)->toBe('webhook.test')
        ->and($fake->lastWebhookTestEventId())->toStartWith('evt_');
});

it('changes nothing when part of an update is refused', function (): void {
    $fake = whfFake();
    $endpoint = $fake->seedWebhookEndpoint(['url' => WHF_URL, 'events' => ['video.ready']]);

    expect(whfReason(fn () => $fake->updateWebhookEndpoint($endpoint->id, url: 'http://insecure.example/x', events: ['video.failed'])))->toBe(Reason::WebhookUrlNotHttps);

    $after = $fake->getWebhookEndpoint($endpoint->id);

    expect($after->url)->toBe(WHF_URL)->and($after->events)->toBe(['video.ready']);
});

it('refuses an empty update before recording anything', function (): void {
    $fake = whfFake();
    $endpoint = $fake->seedWebhookEndpoint();

    expect(fn () => $fake->updateWebhookEndpoint($endpoint->id))->toThrow(InvalidArgumentException::class);
    $fake->assertNotCalled('updateWebhookEndpoint');
});

it('pages the delivery log newest first with a cursor bound to the endpoint', function (): void {
    $fake = whfFake();
    $endpoint = $fake->seedWebhookEndpoint();
    $other = $fake->seedWebhookEndpoint(['url' => 'https://other.example/hook']);

    foreach (range(1, 5) as $number) {
        $fake->seedWebhookDelivery($endpoint->id, ['event_id' => 'evt_'.$number]);
    }

    $first = $fake->listWebhookDeliveries($endpoint->id, null, 2);
    $second = $fake->listWebhookDeliveries($endpoint->id, $first->nextCursor, 2);
    $third = $fake->listWebhookDeliveries($endpoint->id, $second->nextCursor, 2);

    expect(array_map(fn ($row) => $row->eventId, $first->deliveries))->toBe(['evt_5', 'evt_4'])
        ->and(array_map(fn ($row) => $row->eventId, $second->deliveries))->toBe(['evt_3', 'evt_2'])
        ->and(array_map(fn ($row) => $row->eventId, $third->deliveries))->toBe(['evt_1'])
        ->and($third->nextCursor)->toBeNull()
        ->and(whfReason(fn () => $fake->listWebhookDeliveries($other->id, $first->nextCursor)))->toBe(Reason::InvalidCursor)
        ->and(whfReason(fn () => $fake->listWebhookDeliveries($endpoint->id, 'garbage')))->toBe(Reason::InvalidCursor)
        ->and(whfReason(fn () => $fake->listWebhookDeliveries($endpoint->id, null, 101)))->toBe(Reason::ValidationFailed);
});

it('delivers a queued rate limit failure on the test route with Retry-After', function (): void {
    $fake = whfFake();
    $endpoint = $fake->seedWebhookEndpoint();
    $fake->failNextWithReason(Reason::WebhookActionRateLimited);

    try {
        $fake->sendWebhookTest($endpoint->id);
        $thrown = null;
    } catch (VideoCoreApiException $exception) {
        $thrown = $exception;
    }

    expect($thrown?->status)->toBe(429)
        ->and($thrown->retryAfterSeconds)->toBe(60)
        ->and($fake->sendWebhookTest($endpoint->id)->eventId)->toStartWith('evt_');
});

it('deletes the delivery log together with the endpoint', function (): void {
    $fake = whfFake();
    $endpoint = $fake->seedWebhookEndpoint();
    $fake->seedWebhookDelivery($endpoint->id);

    $fake->deleteWebhookEndpoint($endpoint->id);

    expect($fake->webhookEndpoints())->toBe([])
        ->and(whfReason(fn () => $fake->listWebhookDeliveries($endpoint->id)))->toBe(Reason::WebhookEndpointNotFound);
});

it('lists the queued test event in the delivery log as pending and lets a test update it', function (): void {
    $fake = whfFake();
    $endpoint = $fake->seedWebhookEndpoint();

    $event = $fake->sendWebhookTest($endpoint->id);
    $delivery = $fake->listWebhookDeliveries($endpoint->id)->deliveries[0];

    expect($delivery->eventId)->toBe($event->eventId)
        ->and($delivery->eventType)->toBe('webhook.test')
        ->and($delivery->status)->toBe('pending')
        ->and($delivery->attempts)->toBe(0);

    $fake->updateWebhookDelivery($event->eventId, ['status' => 'succeeded', 'attempts' => 1]);

    expect($fake->listWebhookDeliveries($endpoint->id)->deliveries[0]->status)->toBe('succeeded');
});
