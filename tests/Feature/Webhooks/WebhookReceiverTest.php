<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Core45\VideoCore\Webhooks\WebhookEventStore;
use Core45\VideoCore\Webhooks\WebhookOutcome;
use Core45\VideoCore\Webhooks\WebhookSignatureVerifier;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

const WEBHOOK_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';
const WEBHOOK_OTHER_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000aa';
const WEBHOOK_SECRET = 'vcwh_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const WEBHOOK_OLD_SECRET = 'vcwh_bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const WEBHOOK_NOW = 1795356190;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::createFromTimestamp(WEBHOOK_NOW, 'UTC'));
    Fixtures::configure();
    config([
        'videocore.webhooks.enabled' => true,
        'videocore.webhooks.secret' => WEBHOOK_SECRET,
        'videocore.webhooks.previous_secret' => null,
    ]);
    CurrentAccount::remember(WEBHOOK_ACCOUNT);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * The test signer, written from the receiver contract (VideoCore docs/api/v1-webhooks.md section 2),
 * not by calling the package: `v1=` + lowercase hex HMAC-SHA256 of "{timestamp}.{raw body}", keyed with
 * the whole `vcwh_...` secret.
 */
function webhookSign(string $secret, int $timestamp, string $body): string
{
    return 'v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
}

function webhookApi(): FakeVideoCoreApi
{
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $fake);

    return $fake;
}

/**
 * @param  array<string, mixed>  $data
 */
function webhookBody(string $type, array $data, string $eventId = 'evt_01jdx3k9q8m4t6v2b7n5c1r0aa', string $accountId = WEBHOOK_ACCOUNT): string
{
    return json_encode([
        'id' => $eventId,
        'type' => $type,
        'api_version' => 'v1',
        'created_at' => '2026-11-22T14:03:09Z',
        'account_id' => $accountId,
        'data' => $data,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

/**
 * Sends raw bytes: postJson() would re-encode the body and break the signature.
 *
 * @param  array<string, string>  $headers
 */
function webhookPost(string $body, array $headers): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call('POST', '/videocore/webhook', [], [], [], $server, $body);
}

function webhookSend(string $body, string $secret = WEBHOOK_SECRET, int $timestamp = WEBHOOK_NOW): TestResponse
{
    return webhookPost($body, [
        'VideoCore-Event-Id' => 'evt_header_is_not_signed',
        'VideoCore-Event-Type' => 'video.ready',
        'VideoCore-Timestamp' => (string) $timestamp,
        'VideoCore-Signature' => webhookSign($secret, $timestamp, $body),
    ]);
}

function webhookRow(string $videoId): ?VideoCoreVideo
{
    return VideoCoreVideo::query()->where('video_id', $videoId)->first();
}

function webhookOutcome(string $eventId = 'evt_01jdx3k9q8m4t6v2b7n5c1r0aa'): ?WebhookOutcome
{
    return resolve(WebhookEventStore::class)->find($eventId)?->outcome;
}

it('matches the fixed vector of the contract and accepts it', function (): void {
    // Copied byte for byte from VideoCore docs/api/v1-webhooks.md section 12 (commit 306764a), where it
    // was computed with the sender's WebhookSignature::sign() and with openssl. Re-checked by hand on
    // 2026-11-22 with `printf '%s' "1900000000.$body" | openssl dgst -sha256 -hmac "$secret"` and
    // `php -r 'echo hash_hmac("sha256", "1900000000.".$body, $secret);'`: both gave the value below.
    $secret = 'vcwh_0123456789abcdef0123456789abcdef0123456789abcdef';
    $timestamp = 1900000000;
    $body = '{"id":"evt_01jd0000000000000000000000","type":"webhook.test","api_version":"v1","created_at":"2030-03-17T17:20:00Z","account_id":"0198c7a2-0000-7000-8000-0000000000ac","data":{"message":"This is a test event."}}';
    $expected = 'v1=f6711148c60e7ea419997c64b287d34ead6e42049ec1980f3e19bdb7667696af';

    expect(strlen($body))->toBe(211)
        ->and(webhookSign($secret, $timestamp, $body))->toBe($expected)
        ->and(WebhookSignatureVerifier::sign($secret, $timestamp, $body))->toBe($expected);

    CarbonImmutable::setTestNow(CarbonImmutable::createFromTimestamp($timestamp, 'UTC'));
    config(['videocore.webhooks.secret' => $secret]);
    CurrentAccount::remember('0198c7a2-0000-7000-8000-0000000000ac');
    $fake = webhookApi();

    webhookPost($body, ['VideoCore-Timestamp' => (string) $timestamp, 'VideoCore-Signature' => $expected])
        ->assertOk()
        ->assertContent('');

    expect(webhookOutcome('evt_01jd0000000000000000000000'))->toBe(WebhookOutcome::Test);
    $fake->assertNothingCalled();
});

it('refreshes the video from the API on a valid signature', function (): void {
    $fake = webhookApi();
    $video = $fake->seedVideo(['title' => 'Lesson from the API']);

    webhookSend(webhookBody('video.ready', ['video' => ['id' => $video->id]]))->assertOk()->assertContent('');

    expect(webhookRow($video->id)?->title)->toBe('Lesson from the API')
        ->and(webhookOutcome())->toBe(WebhookOutcome::Refreshed);
    $fake->assertCalled('getVideo', 1);
    $fake->assertNotCalled('account');
});

it('refuses every tampered request with a bare 401 and writes nothing', function (Closure $tamper): void {
    $fake = webhookApi();
    $video = $fake->seedVideo();
    $body = webhookBody('video.ready', ['video' => ['id' => $video->id]]);
    $headers = [
        'VideoCore-Timestamp' => (string) WEBHOOK_NOW,
        'VideoCore-Signature' => webhookSign(WEBHOOK_SECRET, WEBHOOK_NOW, $body),
    ];

    [$body, $headers] = $tamper($body, $headers);

    webhookPost($body, $headers)->assertStatus(401)->assertContent('');

    expect(VideoCoreVideo::query()->count())->toBe(0)
        ->and(DB::table('videocore_webhook_events')->count())->toBe(0);
    $fake->assertNothingCalled();
})->with([
    'one body byte changed' => [fn (string $body, array $headers): array => [str_replace('"v1"', '"v2"', $body), $headers]],
    'wrong secret' => [fn (string $body, array $headers): array => [$body, [...$headers, 'VideoCore-Signature' => webhookSign('vcwh_cccccccccccccccccccccccccccccccccccccccccccccccc', WEBHOOK_NOW, $body)]]],
    'timestamp 301 s old' => [fn (string $body, array $headers): array => [$body, ['VideoCore-Timestamp' => (string) (WEBHOOK_NOW - 301), 'VideoCore-Signature' => webhookSign(WEBHOOK_SECRET, WEBHOOK_NOW - 301, $body)]]],
    'timestamp 301 s ahead' => [fn (string $body, array $headers): array => [$body, ['VideoCore-Timestamp' => (string) (WEBHOOK_NOW + 301), 'VideoCore-Signature' => webhookSign(WEBHOOK_SECRET, WEBHOOK_NOW + 301, $body)]]],
    'signature header missing' => [fn (string $body, array $headers): array => [$body, ['VideoCore-Timestamp' => $headers['VideoCore-Timestamp']]]],
    'timestamp header missing' => [fn (string $body, array $headers): array => [$body, ['VideoCore-Signature' => $headers['VideoCore-Signature']]]],
    'no headers' => [fn (string $body, array $headers): array => [$body, []]],
    'signed timestamp swapped for another' => [fn (string $body, array $headers): array => [$body, [...$headers, 'VideoCore-Timestamp' => (string) (WEBHOOK_NOW - 1)]]],
    'timestamp not digits' => [fn (string $body, array $headers): array => [$body, [...$headers, 'VideoCore-Timestamp' => WEBHOOK_NOW.'.0']]],
    'other scheme prefix' => [fn (string $body, array $headers): array => [$body, [...$headers, 'VideoCore-Signature' => 'v2='.substr($headers['VideoCore-Signature'], 3)]]],
    'bare hex without prefix' => [fn (string $body, array $headers): array => [$body, [...$headers, 'VideoCore-Signature' => substr($headers['VideoCore-Signature'], 3)]]],
    'uppercase scheme' => [fn (string $body, array $headers): array => [$body, [...$headers, 'VideoCore-Signature' => 'V1='.substr($headers['VideoCore-Signature'], 3)]]],
]);

it('accepts a timestamp exactly 300 s away in either direction', function (int $offset): void {
    webhookApi();

    webhookSend(webhookBody('webhook.test', ['message' => 'This is a test event.']), timestamp: WEBHOOK_NOW + $offset)->assertOk();
})->with([-300, 300]);

it('accepts a matching v1 entry among several in the header', function (): void {
    webhookApi();
    $body = webhookBody('webhook.test', ['message' => 'This is a test event.']);

    webhookPost($body, [
        'VideoCore-Timestamp' => (string) WEBHOOK_NOW,
        'VideoCore-Signature' => 'v1='.str_repeat('0', 64).', '.webhookSign(WEBHOOK_SECRET, WEBHOOK_NOW, $body),
    ])->assertOk();
});

it('accepts the previous secret during a rotation', function (): void {
    webhookApi();
    config(['videocore.webhooks.previous_secret' => WEBHOOK_OLD_SECRET]);

    webhookSend(webhookBody('webhook.test', ['message' => 'This is a test event.']), WEBHOOK_OLD_SECRET)->assertOk();

    config(['videocore.webhooks.previous_secret' => null]);

    webhookSend(webhookBody('webhook.test', ['message' => 'x'], 'evt_second'), WEBHOOK_OLD_SECRET)->assertStatus(401);
});

it('treats a second delivery of the same event id as a no-op', function (): void {
    $fake = webhookApi();
    $video = $fake->seedVideo();
    $body = webhookBody('video.ready', ['video' => ['id' => $video->id]]);

    webhookSend($body)->assertOk();
    webhookSend($body, timestamp: WEBHOOK_NOW + 60)->assertOk()->assertContent('');

    $fake->assertCalled('getVideo', 1);
    expect(DB::table('videocore_webhook_events')->count())->toBe(1);
});

it('deduplicates on the signed body id, never on the unsigned header', function (): void {
    $fake = webhookApi();
    $video = $fake->seedVideo();
    $body = webhookBody('video.ready', ['video' => ['id' => $video->id]]);

    foreach (['evt_header_one', 'evt_header_two'] as $headerId) {
        webhookPost($body, [
            'VideoCore-Event-Id' => $headerId,
            'VideoCore-Timestamp' => (string) WEBHOOK_NOW,
            'VideoCore-Signature' => webhookSign(WEBHOOK_SECRET, WEBHOOK_NOW, $body),
        ])->assertOk();
    }

    $fake->assertCalled('getVideo', 1);
    expect(resolve(WebhookEventStore::class)->find('evt_01jdx3k9q8m4t6v2b7n5c1r0aa'))->not->toBeNull();
});

it('answers a bare 404 while disabled or without a secret', function (array $settings): void {
    $fake = webhookApi();
    config($settings);

    webhookSend(webhookBody('webhook.test', ['message' => 'This is a test event.']))->assertNotFound()->assertContent('');

    $fake->assertNothingCalled();
    expect(DB::table('videocore_webhook_events')->count())->toBe(0);
})->with([
    'disabled' => [['videocore.webhooks.enabled' => false]],
    'no secret' => [['videocore.webhooks.secret' => null]],
    'blank secret' => [['videocore.webhooks.secret' => '  ']],
]);

it('ignores an event of another account and leaves the mirror untouched', function (): void {
    $fake = webhookApi();
    $video = $fake->seedVideo();

    webhookSend(webhookBody('video.ready', ['video' => ['id' => $video->id]], accountId: WEBHOOK_OTHER_ACCOUNT))->assertOk();

    expect(webhookRow($video->id))->toBeNull()
        ->and(webhookOutcome())->toBe(WebhookOutcome::Ignored);
    $fake->assertNothingCalled();
});

it('ignores every event while the shop account is unknown', function (): void {
    $fake = webhookApi();
    $video = $fake->seedVideo();
    Fixtures::configure('b');

    webhookSend(webhookBody('video.ready', ['video' => ['id' => $video->id]]))->assertOk();

    expect(webhookOutcome())->toBe(WebhookOutcome::Ignored);
    $fake->assertNothingCalled();
});

it('never lets forged payload state reach the mirror', function (): void {
    $fake = webhookApi();
    $video = $fake->seedVideo(['title' => 'The real title', 'state' => 'ready']);

    $forged = [
        'id' => $video->id,
        'title' => 'Forged title',
        'state' => 'deleted',
        'embed_rules' => [['id' => '0198c7a2-0000-7000-8000-0000000000a1', 'origin' => 'https://forged.example', 'path_mode' => 'off', 'path_rule' => null, 'created_at' => '2026-11-22T14:00:00Z']],
        'updated_at' => '2099-01-01T00:00:00Z',
    ];

    webhookSend(webhookBody('video.deleted', ['video' => $forged]))->assertOk();

    $row = webhookRow($video->id);
    expect($row?->title)->toBe('The real title')
        ->and($row?->state_code)->toBe('ready')
        ->and($row?->deleted_at_remote)->toBeNull()
        ->and($row?->embed_rules)->toBe([])
        ->and(webhookOutcome())->toBe(WebhookOutcome::Refreshed);
});

it('turns a video the API reports deleted into a tombstone', function (): void {
    $fake = webhookApi();
    $video = $fake->seedVideo(['state' => 'deleted']);
    VideoCoreVideo::factory()->forAccount(WEBHOOK_ACCOUNT)->create([
        'video_id' => $video->id,
        'remote_updated_at' => CarbonImmutable::now()->subHour(),
    ]);

    webhookSend(webhookBody('video.deleted', ['video' => ['id' => $video->id, 'state' => 'deleted', 'updated_at' => '2026-11-22T14:03:09Z']]))->assertOk();

    $row = webhookRow($video->id);
    expect($row?->state_code)->toBe('deleted')
        ->and($row?->deleted_at_remote)->not->toBeNull()
        ->and($row?->isTombstone())->toBeTrue()
        ->and(webhookOutcome())->toBe(WebhookOutcome::Tombstoned);
});

it('removes the row when the API answers video_not_found', function (): void {
    webhookApi();
    $videoId = '0198c7a2-0000-7000-8000-0000000000c1';
    VideoCoreVideo::factory()->forAccount(WEBHOOK_ACCOUNT)->create(['video_id' => $videoId]);

    webhookSend(webhookBody('video.archived', ['video' => ['id' => $videoId]]))->assertOk();

    expect(webhookRow($videoId))->toBeNull()
        ->and(webhookOutcome())->toBe(WebhookOutcome::Forgotten);
});

it('acknowledges an API failure and leaves the change to the sync', function (): void {
    $fake = webhookApi();
    $video = $fake->seedVideo();
    $fake->failNextWithReason(Reason::ApiKeyRevoked);
    $timeout = config('videocore.timeout');

    webhookSend(webhookBody('video.ready', ['video' => ['id' => $video->id]]))->assertOk();

    expect(webhookRow($video->id))->toBeNull()
        ->and(webhookOutcome())->toBe(WebhookOutcome::Deferred)
        ->and(config('videocore.timeout'))->toBe($timeout);
});

it('records a quota event, drops the cached account and keeps the latest readable', function (): void {
    $fake = webhookApi();

    webhookSend(webhookBody('quota.threshold_reached', [
        'quota_type' => 'transfer',
        'threshold' => 85,
        'period' => ['starts_at' => '2026-11-01T00:00:00Z', 'ends_at' => '2026-12-01T00:00:00Z'],
    ], 'evt_quota_one'))->assertOk();
    webhookSend(webhookBody('quota.capacity_restored', ['quota_type' => 'transfer', 'period' => null], 'evt_quota_two'))->assertOk();

    $latest = resolve(WebhookEventStore::class)->latestAccountEvent(WEBHOOK_ACCOUNT);

    expect($latest?->event_type)->toBe('quota.capacity_restored')
        ->and($latest?->detailsArray())->toBe(['quota_type' => 'transfer'])
        ->and(resolve(WebhookEventStore::class)->find('evt_quota_one')?->detailsArray())->toBe([
            'quota_type' => 'transfer',
            'threshold' => 85,
            'period_starts_at' => '2026-11-01T00:00:00Z',
            'period_ends_at' => '2026-12-01T00:00:00Z',
        ])
        ->and(resolve(WebhookEventStore::class)->latestAccountEvent(WEBHOOK_OTHER_ACCOUNT))->toBeNull();
    $fake->assertCalled('forgetCache', 2);
    $fake->assertNotCalled('account');
});

it('acknowledges unknown event types and api versions as ignored', function (string $body): void {
    $fake = webhookApi();

    webhookSend($body)->assertOk();

    expect(webhookOutcome())->toBe(WebhookOutcome::Ignored);
    $fake->assertNothingCalled();
})->with([
    'unknown type' => [webhookBody('video.renamed', ['video' => ['id' => '0198c7a2-0000-7000-8000-000000000001']])],
    'other api version' => [str_replace('"api_version":"v1"', '"api_version":"v2"', webhookBody('video.ready', ['video' => ['id' => '0198c7a2-0000-7000-8000-000000000001']]))],
    'video id not a uuid' => [webhookBody('video.ready', ['video' => ['id' => '../../etc']])],
]);

it('answers 400 to a signed body that is not a usable envelope', function (string $body): void {
    $fake = webhookApi();

    webhookSend($body)->assertStatus(400)->assertContent('');

    expect(DB::table('videocore_webhook_events')->count())->toBe(0);
    $fake->assertNothingCalled();
})->with([
    'not json' => ['{"id":"evt_x",'],
    'json scalar' => ['"hello"'],
    'no id' => ['{"type":"webhook.test"}'],
    'id not a string' => ['{"id":5,"type":"webhook.test"}'],
]);

it('refuses a body above the size cap before verifying it', function (): void {
    $fake = webhookApi();
    config(['videocore.webhooks.max_body_bytes' => 1024]);
    $body = webhookBody('webhook.test', ['message' => str_repeat('a', 2000)]);

    webhookSend($body)->assertStatus(413)->assertContent('');

    expect(DB::table('videocore_webhook_events')->count())->toBe(0);
    $fake->assertNothingCalled();
});

it('never logs the secret, the signature or the body', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    $fake = webhookApi();
    $video = $fake->seedVideo();
    $body = webhookBody('video.ready', ['video' => ['id' => $video->id, 'title' => 'Body marker 7c1f']]);
    $signature = webhookSign(WEBHOOK_SECRET, WEBHOOK_NOW, $body);

    webhookSend($body)->assertOk();
    webhookPost($body, ['VideoCore-Timestamp' => (string) WEBHOOK_NOW, 'VideoCore-Signature' => 'v1='.str_repeat('f', 64)])->assertStatus(401);
    $fake->failNextAsUnavailable();
    webhookSend(webhookBody('video.ready', ['video' => ['id' => $video->id, 'title' => 'Body marker 7c1f']], 'evt_other'))->assertOk();
    webhookSend('{"id":"evt_x", "title":"Body marker 7c1f"')->assertStatus(400);

    $all = implode("\n", $logged);
    expect($logged)->not->toBeEmpty()
        ->and($all)->not->toContain(WEBHOOK_SECRET)
        ->and($all)->not->toContain(substr(WEBHOOK_SECRET, 5))
        ->and($all)->not->toContain(substr($signature, 3))
        ->and($all)->not->toContain(str_repeat('f', 64))
        ->and($all)->not->toContain('Body marker 7c1f');
});

it('registers the endpoint outside the web group without a throttle in front of the signature check', function (): void {
    $route = Route::getRoutes()->getByName('videocore.webhooks.receive');
    $middleware = $route->gatherMiddleware();
    $stack = resolve(Router::class)->gatherRouteMiddleware($route);

    expect($route->uri())->toBe('videocore/webhook')
        ->and($route->methods())->toContain('POST')
        ->and($middleware)->toBe([])
        ->and($stack)->not->toContain(
            StartSession::class,
            PreventRequestForgery::class,
            EncryptCookies::class,
            Authenticate::class,
        );
});

it('sets no cookie and starts no session', function (): void {
    webhookApi();

    $response = webhookSend(webhookBody('webhook.test', ['message' => 'This is a test event.']))->assertOk();

    expect($response->headers->getCookies())->toBe([]);
});

it('prunes events older than 30 days', function (): void {
    $store = resolve(WebhookEventStore::class);
    DB::table('videocore_webhook_events')->insert([
        ['event_id' => 'evt_old', 'event_type' => 'webhook.test', 'outcome' => 'test', 'received_at' => '2026-10-01 00:00:00'],
        ['event_id' => 'evt_new', 'event_type' => 'webhook.test', 'outcome' => 'test', 'received_at' => CarbonImmutable::now('UTC')->subDays(29)->format('Y-m-d H:i:s')],
    ]);

    expect($store->prune())->toBe(1)
        ->and($store->find('evt_old'))->toBeNull()
        ->and($store->find('evt_new'))->not->toBeNull();
});

it('schedules the pruning once a day on one server', function (): void {
    $events = collect(resolve(Schedule::class)->events())
        ->filter(fn ($event): bool => $event->description === 'videocore:webhooks-prune');

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('47 3 * * *')
        ->and($events->first()->onOneServer)->toBeTrue();
});
