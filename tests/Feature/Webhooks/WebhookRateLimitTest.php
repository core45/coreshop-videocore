<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Core45\VideoCore\Webhooks\WebhookEventStore;
use Core45\VideoCore\Webhooks\WebhookOutcome;
use Core45\VideoCore\Webhooks\WebhookSignatureVerifier;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

const LIMIT_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';
const LIMIT_SECRET = 'vcwh_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const LIMIT_NOW = 1795356190;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::createFromTimestamp(LIMIT_NOW, 'UTC'));
    Fixtures::configure();
    config([
        'videocore.webhooks.enabled' => true,
        'videocore.webhooks.secret' => LIMIT_SECRET,
        'videocore.webhooks.previous_secret' => null,
        'videocore.webhooks.per_minute' => 3,
    ]);
    CurrentAccount::remember(LIMIT_ACCOUNT);
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function limitTestBody(string $eventId): string
{
    return json_encode([
        'id' => $eventId,
        'type' => 'webhook.test',
        'api_version' => 'v1',
        'created_at' => '2026-11-22T14:03:09Z',
        'account_id' => LIMIT_ACCOUNT,
        'data' => ['message' => 'This is a test event.'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

/**
 * Sends raw bytes from one client address (behind a proxy every client shares one).
 */
function limitPost(string $body, ?string $signature, string $ip = '10.0.0.1'): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip, 'HTTP_VIDEOCORE_TIMESTAMP' => (string) LIMIT_NOW];

    if ($signature !== null) {
        $server['HTTP_VIDEOCORE_SIGNATURE'] = $signature;
    }

    return test()->call('POST', '/videocore/webhook', [], [], [], $server, $body);
}

function limitSigned(string $body): string
{
    return 'v1='.hash_hmac('sha256', LIMIT_NOW.'.'.$body, LIMIT_SECRET);
}

it('still accepts a validly signed delivery after junk from the same address used up the limit', function (): void {
    foreach (range(1, 3) as $attempt) {
        limitPost(limitTestBody('evt_junk_'.$attempt), null)->assertStatus(401);
    }

    $body = limitTestBody('evt_real_delivery');

    limitPost($body, limitSigned($body))->assertOk()->assertContent('');

    expect(resolve(WebhookEventStore::class)->find('evt_real_delivery')?->outcome)->toBe(WebhookOutcome::Test);
});

it('answers junk beyond the failure limit with a bare 429, per client address', function (): void {
    foreach (range(1, 3) as $attempt) {
        limitPost(limitTestBody('evt_junk_'.$attempt), 'v1='.str_repeat('0', 64))->assertStatus(401);
    }

    limitPost(limitTestBody('evt_junk_4'), 'v1='.str_repeat('0', 64))->assertStatus(429)->assertContent('');
    limitPost(limitTestBody('evt_junk_5'), null, '10.0.0.2')->assertStatus(401);

    expect(DB::table('videocore_webhook_events')->count())->toBe(0);
});

it('never counts validly signed deliveries against the limit', function (): void {
    foreach (range(1, 5) as $attempt) {
        $body = limitTestBody('evt_real_'.$attempt);
        limitPost($body, limitSigned($body))->assertOk();
    }

    limitPost(limitTestBody('evt_junk'), null)->assertStatus(401);
});

it('stops logging refusals once a client is over the limit', function (): void {
    $logged = 0;
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        if (str_starts_with($event->message, 'VideoCore webhook')) {
            $logged++;
        }
    });

    foreach (range(1, 10) as $attempt) {
        limitPost(limitTestBody('evt_junk_'.$attempt), null);
    }

    expect($logged)->toBe(3);
});

it('refuses an oversized body before any hashing', function (bool $announced): void {
    config(['videocore.webhooks.max_body_bytes' => 1024]);
    $this->mock(WebhookSignatureVerifier::class)->shouldNotReceive('verifyRequest');
    $padding = $announced ? 10 : 2000;
    $body = json_encode(['id' => 'evt_big', 'type' => 'webhook.test', 'pad' => str_repeat('a', $padding)], JSON_THROW_ON_ERROR);
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_VIDEOCORE_TIMESTAMP' => (string) LIMIT_NOW, 'HTTP_VIDEOCORE_SIGNATURE' => limitSigned($body)];

    if ($announced) {
        // A small body that announces a large one: the announced length alone must refuse it.
        $server['CONTENT_LENGTH'] = '999999';
    }

    $this->call('POST', '/videocore/webhook', [], [], [], $server, $body)->assertStatus(413)->assertContent('');

    expect(DB::table('videocore_webhook_events')->count())->toBe(0);
})->with(['announced length' => true, 'actual length only' => false]);
