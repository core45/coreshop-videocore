<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Schedule\SyncPollTask;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Core45\VideoCore\Webhooks\RefreshVideoFromWebhook;
use Core45\VideoCore\Webhooks\WebhookEventStore;
use Core45\VideoCore\Webhooks\WebhookOutcome;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

const LOST_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';
const LOST_SECRET = 'vcwh_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const LOST_NOW = 1795356190;
const LOST_EVENT = 'evt_01jdx3k9q8m4t6v2b7n5c1r0cc';
const LOST_VIDEO = '0198c7a2-0000-7000-8000-000000000001';

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::createFromTimestamp(LOST_NOW, 'UTC'));
    Fixtures::configure();
    config([
        'videocore.webhooks.enabled' => true,
        'videocore.webhooks.secret' => LOST_SECRET,
        'videocore.webhooks.previous_secret' => null,
    ]);
    CurrentAccount::remember(LOST_ACCOUNT);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * One signed delivery attempt, timestamped with the (frozen) current time.
 */
function lostDeliver(string $videoId, string $type = 'video.ready'): TestResponse
{
    $body = json_encode([
        'id' => LOST_EVENT,
        'type' => $type,
        'api_version' => 'v1',
        'created_at' => '2026-11-22T14:03:09Z',
        'account_id' => LOST_ACCOUNT,
        'data' => $type === 'video.ready' ? ['video' => ['id' => $videoId]] : ['quota_type' => 'storage', 'threshold' => 80, 'period' => '2026-11'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $now = CarbonImmutable::now()->getTimestamp();

    return test()->call('POST', '/videocore/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_VIDEOCORE_TIMESTAMP' => (string) $now,
        'HTTP_VIDEOCORE_SIGNATURE' => 'v1='.hash_hmac('sha256', $now.'.'.$body, LOST_SECRET),
    ], $body);
}

function lostApi(): FakeVideoCoreApi
{
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $fake);

    return $fake;
}

/**
 * An API whose every getVideo() call crashes with a non-API error (for example a bug while applying it).
 */
function lostCrashingApi(): VideoCoreApi
{
    $api = Mockery::mock(VideoCoreApi::class);
    $api->shouldReceive('getVideo')->andThrow(new RuntimeException('boom while applying'));
    app()->instance(VideoCoreApi::class, $api);

    return $api;
}

function lostInsert(string $eventId, string $outcome, int $receivedAgo, ?int $processedAgo = null): void
{
    DB::table('videocore_webhook_events')->insert([
        'event_id' => $eventId,
        'event_type' => 'video.ready',
        'account_id' => LOST_ACCOUNT,
        'video_id' => LOST_VIDEO,
        'outcome' => $outcome,
        'received_at' => CarbonImmutable::now('UTC')->subSeconds($receivedAgo)->format('Y-m-d H:i:s'),
        'processed_at' => $processedAgo === null ? null : CarbonImmutable::now('UTC')->subSeconds($processedAgo)->format('Y-m-d H:i:s'),
    ]);
}

function lostPollRuns(): bool
{
    $schedule = new Schedule;
    (new SyncPollTask)->schedule($schedule);

    return $schedule->events()[0]->filtersPass(app());
}

it('processes the sender\'s earliest first retry, 48 seconds after a failed delivery', function (): void {
    $fake = lostApi();
    $video = $fake->seedVideo();
    lostInsert(LOST_EVENT, 'pending', 48);
    DB::table('videocore_webhook_events')->where('event_id', LOST_EVENT)->update(['video_id' => $video->id]);

    lostDeliver($video->id)->assertOk();

    $fake->assertCalled('getVideo', 1);
    expect(resolve(WebhookEventStore::class)->find(LOST_EVENT)?->outcome)->toBe(WebhookOutcome::Refreshed);
});

it('derives the reclaim threshold from the api timeout and keeps it below the first retry', function (int $apiTimeout, int $retryWait, int $expected): void {
    config(['videocore.webhooks.api_timeout' => $apiTimeout, 'videocore.retry.max_wait_seconds' => $retryWait]);

    expect(WebhookSettings::stuckAfterSeconds())->toBe($expected)
        ->and(WebhookSettings::stuckAfterSeconds())->toBeGreaterThan(WebhookSettings::apiTimeoutSeconds())
        ->and(WebhookSettings::stuckAfterSeconds())->toBeLessThan(48);
})->with([
    'defaults' => [5, 2, 22],
    'shortest' => [1, 0, 13],
    'longest allowed timeout' => [10, 2, 32],
    'timeout above the cap' => [300, 2, 32],
    'very long retry wait' => [10, 60, 45],
]);

it('lets an immediate retry process an event whose first delivery failed synchronously', function (): void {
    $api = Mockery::mock(VideoCoreApi::class);
    $api->shouldReceive('forgetCache')->once()->andThrow(new RuntimeException('cache down'));
    $api->shouldReceive('forgetCache')->once();
    app()->instance(VideoCoreApi::class, $api);

    lostDeliver(LOST_VIDEO, 'quota.threshold_reached')->assertStatus(500);
    lostDeliver(LOST_VIDEO, 'quota.threshold_reached')->assertOk();

    expect(resolve(WebhookEventStore::class)->find(LOST_EVENT)?->outcome)->toBe(WebhookOutcome::Recorded);
});

it('records a refresh that crashed after the 200 as failed and reports it', function (): void {
    Exceptions::fake();
    lostCrashingApi();

    lostDeliver(LOST_VIDEO)->assertOk();

    expect(resolve(WebhookEventStore::class)->find(LOST_EVENT)?->outcome)->toBe(WebhookOutcome::Failed);
    Exceptions::assertReported(RuntimeException::class);
});

it('records a queued refresh that the worker gave up on as failed', function (): void {
    lostInsert(LOST_EVENT, 'pending', 5);

    new RefreshVideoFromWebhook(LOST_EVENT, LOST_ACCOUNT, LOST_VIDEO)->failed(new RuntimeException('timed out'));

    expect(resolve(WebhookEventStore::class)->find(LOST_EVENT)?->outcome)->toBe(WebhookOutcome::Failed);
});

it('runs the poll after a failed or deferred refresh even when an earlier one succeeded', function (string $outcome): void {
    lostInsert('evt_ok', 'refreshed', 300, 300);
    lostInsert('evt_bad', $outcome, 900, 60);

    expect(lostPollRuns())->toBeTrue();
})->with(['deferred', 'failed']);

it('still skips the poll when the last failure is older than ten minutes', function (): void {
    lostInsert('evt_ok', 'refreshed', 300, 300);
    lostInsert('evt_bad', 'failed', 3600, 900);

    expect(lostPollRuns())->toBeFalse();
});

it('keeps received_at as the time of first receipt when a stuck row is reclaimed', function (): void {
    $fake = lostApi();
    $video = $fake->seedVideo();
    lostInsert(LOST_EVENT, 'pending', 120);
    DB::table('videocore_webhook_events')->where('event_id', LOST_EVENT)->update(['video_id' => $video->id]);
    $firstReceipt = CarbonImmutable::now('UTC')->subSeconds(120)->format('Y-m-d H:i:s');

    lostDeliver($video->id)->assertOk();

    $row = DB::table('videocore_webhook_events')->where('event_id', LOST_EVENT)->first();
    expect($row->received_at)->toBe($firstReceipt)
        ->and($row->claimed_at)->toBe(CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'))
        ->and(resolve(WebhookEventStore::class)->lastAcceptedAt(videoEventsOnly: true)?->format('Y-m-d H:i:s'))->toBe($firstReceipt);
});

it('calls the API once when a queued job that was only waiting runs after its event was reclaimed', function (): void {
    config(['queue.default' => 'database']);
    Queue::fake();
    $fake = lostApi();
    $video = $fake->seedVideo();

    lostDeliver($video->id)->assertOk();
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(48));
    lostDeliver($video->id)->assertOk();

    $jobs = Queue::pushed(RefreshVideoFromWebhook::class)->values();
    expect($jobs)->toHaveCount(2);

    foreach ([$jobs[0], $jobs[1], $jobs[1]] as $job) {
        app()->call($job->handle(...));
    }

    $fake->assertCalled('getVideo', 1);
    expect(resolve(WebhookEventStore::class)->find(LOST_EVENT)?->outcome)->toBe(WebhookOutcome::Refreshed);
});
