<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Schedule\SyncPollTask;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Core45\VideoCore\Webhooks\WebhookEventStore;
use Core45\VideoCore\Webhooks\WebhookOutcome;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

const STUCK_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';
const STUCK_SECRET = 'vcwh_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const STUCK_NOW = 1795356190;
const STUCK_EVENT = 'evt_01jdx3k9q8m4t6v2b7n5c1r0bb';

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::createFromTimestamp(STUCK_NOW, 'UTC'));
    Fixtures::configure();
    config([
        'videocore.webhooks.enabled' => true,
        'videocore.webhooks.secret' => STUCK_SECRET,
        'videocore.webhooks.previous_secret' => null,
    ]);
    CurrentAccount::remember(STUCK_ACCOUNT);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function stuckInsert(string $eventId, string $outcome, int $ageSeconds, ?string $videoId = null): void
{
    DB::table('videocore_webhook_events')->insert([
        'event_id' => $eventId,
        'event_type' => $videoId === null ? 'webhook.test' : 'video.ready',
        'account_id' => STUCK_ACCOUNT,
        'video_id' => $videoId,
        'outcome' => $outcome,
        'received_at' => CarbonImmutable::now('UTC')->subSeconds($ageSeconds)->format('Y-m-d H:i:s'),
    ]);
}

function stuckDeliver(string $videoId): void
{
    $body = json_encode([
        'id' => STUCK_EVENT,
        'type' => 'video.ready',
        'api_version' => 'v1',
        'created_at' => '2026-11-22T14:03:09Z',
        'account_id' => STUCK_ACCOUNT,
        'data' => ['video' => ['id' => $videoId]],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

    test()->call('POST', '/videocore/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_VIDEOCORE_TIMESTAMP' => (string) STUCK_NOW,
        'HTTP_VIDEOCORE_SIGNATURE' => 'v1='.hash_hmac('sha256', STUCK_NOW.'.'.$body, STUCK_SECRET),
    ], $body)->assertOk();
}

function stuckApi(): FakeVideoCoreApi
{
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $fake);

    return $fake;
}

it('processes a redelivery whose row is still pending after the reclaim threshold', function (): void {
    $fake = stuckApi();
    $video = $fake->seedVideo();
    stuckInsert(STUCK_EVENT, 'pending', 120, $video->id);

    stuckDeliver($video->id);

    $fake->assertCalled('getVideo', 1);
    expect(resolve(WebhookEventStore::class)->find(STUCK_EVENT)?->outcome)->toBe(WebhookOutcome::Refreshed)
        ->and(DB::table('videocore_webhook_events')->count())->toBe(1);
});

it('leaves a pending row claimed more recently than the reclaim threshold alone', function (): void {
    $fake = stuckApi();
    $video = $fake->seedVideo();
    stuckInsert(STUCK_EVENT, 'pending', 120, $video->id);
    DB::table('videocore_webhook_events')->where('event_id', STUCK_EVENT)->update([
        'claimed_at' => CarbonImmutable::now('UTC')->subSeconds(WebhookSettings::stuckAfterSeconds() - 1)->format('Y-m-d H:i:s'),
    ]);

    stuckDeliver($video->id);

    $fake->assertNothingCalled();
    expect(resolve(WebhookEventStore::class)->find(STUCK_EVENT)?->outcome)->toBe(WebhookOutcome::Pending);
});

it('leaves a finished row alone however old it is', function (string $outcome): void {
    $fake = stuckApi();
    $video = $fake->seedVideo();
    stuckInsert(STUCK_EVENT, $outcome, 7200, $video->id);

    stuckDeliver($video->id);

    $fake->assertNothingCalled();
    expect(resolve(WebhookEventStore::class)->find(STUCK_EVENT)?->outcome->value)->toBe($outcome);
})->with(['refreshed', 'deferred', 'ignored']);

it('lets exactly one of two redeliveries take over a stuck row', function (): void {
    $store = resolve(WebhookEventStore::class);
    stuckInsert(STUCK_EVENT, 'pending', 120);

    expect($store->reclaimStuck(STUCK_EVENT))->toBeString()
        ->and($store->reclaimStuck(STUCK_EVENT))->toBeNull()
        ->and($store->reclaimStuck('evt_unknown'))->toBeNull();
});

it('keeps pending rows for a day when pruning, and prunes finished rows by age', function (): void {
    $store = resolve(WebhookEventStore::class);
    stuckInsert('evt_pending_young', 'pending', 3600 * 12);
    stuckInsert('evt_pending_old', 'pending', 3600 * 24 * 31);
    stuckInsert('evt_done_old', 'refreshed', 3600 * 24 * 31);

    expect($store->prune())->toBe(2)
        ->and($store->find('evt_pending_young'))->not->toBeNull()
        ->and($store->find('evt_pending_old'))->toBeNull()
        ->and($store->find('evt_done_old'))->toBeNull();

    // A short retention still spares a pending row younger than a day.
    stuckInsert('evt_pending_two_hours', 'pending', 7200);
    stuckInsert('evt_done_two_days', 'refreshed', 3600 * 48);

    expect($store->prune(1))->toBe(1)
        ->and($store->find('evt_pending_two_hours'))->not->toBeNull();
});

/**
 * Whether the scheduler would run the poll right now.
 */
function stuckPollRuns(): bool
{
    $schedule = new Schedule;
    (new SyncPollTask)->schedule($schedule);

    return $schedule->events()[0]->filtersPass(app());
}

it('skips the poll while webhooks are on and a video event was accepted in the last ten minutes', function (): void {
    stuckInsert('evt_recent_video', 'refreshed', 300, '0198c7a2-0000-7000-8000-000000000001');

    expect(stuckPollRuns())->toBeFalse();
});

it('runs the poll in every other state', function (string $state): void {
    match ($state) {
        'no event ever' => null,
        'event older than ten minutes' => stuckInsert('evt_a', 'refreshed', 900, '0198c7a2-0000-7000-8000-000000000001'),
        'webhooks disabled' => (function (): void {
            stuckInsert('evt_a', 'refreshed', 60, '0198c7a2-0000-7000-8000-000000000001');
            config(['videocore.webhooks.enabled' => false]);
        })(),
        'no secret' => (function (): void {
            stuckInsert('evt_a', 'refreshed', 60, '0198c7a2-0000-7000-8000-000000000001');
            config(['videocore.webhooks.secret' => null]);
        })(),
        'only a test event' => stuckInsert('evt_a', 'test', 60),
        'only a failed refresh' => stuckInsert('evt_a', 'deferred', 60, '0198c7a2-0000-7000-8000-000000000001'),
        'only an ignored event' => stuckInsert('evt_a', 'ignored', 60, '0198c7a2-0000-7000-8000-000000000001'),
        'only a pending event' => stuckInsert('evt_a', 'pending', 60, '0198c7a2-0000-7000-8000-000000000001'),
    };

    expect(stuckPollRuns())->toBeTrue();
})->with([
    'no event ever',
    'event older than ten minutes',
    'webhooks disabled',
    'no secret',
    'only a test event',
    'only a failed refresh',
    'only an ignored event',
    'only a pending event',
]);

it('still skips the poll when the package is not configured', function (): void {
    config(['videocore.url' => null, 'videocore.api_key' => null]);

    expect(stuckPollRuns())->toBeFalse();
});
