<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Doctor\Checks\SyncFreshnessCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Schedule\SyncFullTask;
use Core45\VideoCore\Schedule\SyncIncrementalTask;
use Core45\VideoCore\Schedule\SyncPollTask;
use Core45\VideoCore\Sync\RunSyncJob;
use Core45\VideoCore\Sync\SyncSettings;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Console\Scheduling\CacheSchedulingMutex;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-22T12:00:00Z'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function syncSurfaceApi(): FakeVideoCoreApi
{
    Fixtures::configure();
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $fake);

    return $fake;
}

/**
 * @return array<string, Event>
 */
function syncEvents(Schedule $schedule): array
{
    $events = [];

    foreach ($schedule->events() as $event) {
        $events[(string) $event->description] = $event;
    }

    return $events;
}

it('registers the three scheduled tasks with the right frequencies and no overlap', function (): void {
    $events = syncEvents(app(Schedule::class));

    expect($events)->toHaveKeys(['videocore:sync', 'videocore:sync-poll', 'videocore:sync-full'])
        ->and($events['videocore:sync']->expression)->toBe('*/5 * * * *')
        ->and($events['videocore:sync-poll']->expression)->toBe('* * * * *')
        ->and($events['videocore:sync-full']->expression)->toBe('17 3 * * *')
        ->and($events['videocore:sync']->withoutOverlapping)->toBeTrue()
        ->and($events['videocore:sync-poll']->withoutOverlapping)->toBeTrue()
        ->and($events['videocore:sync-full']->withoutOverlapping)->toBeTrue();
});

it('runs each task on one server only, which works with the default file cache store', function (): void {
    config(['cache.default' => 'file']);
    $schedule = app(Schedule::class);
    $events = syncEvents($schedule);
    $time = CarbonImmutable::parse('2026-11-22T12:00:00Z')->addMinutes(random_int(1, 100000));
    foreach (['videocore:sync', 'videocore:sync-poll', 'videocore:sync-full'] as $name) {
        expect($events[$name]->onOneServer)->toBeTrue()
            ->and($schedule->serverShouldRun($events[$name], $time))->toBeTrue();
    }

    $mutex = app(CacheSchedulingMutex::class);

    foreach (['videocore:sync', 'videocore:sync-poll', 'videocore:sync-full'] as $name) {
        expect($mutex->create($events[$name], $time))->toBeFalse();
    }
});

it('follows the configured interval and full-run time', function (): void {
    config(['videocore.sync.interval_minutes' => 15, 'videocore.sync.full_at' => '02:30']);
    $schedule = new Schedule;
    (new SyncIncrementalTask)->schedule($schedule);
    (new SyncFullTask)->schedule($schedule);
    $events = syncEvents($schedule);

    expect($events['videocore:sync']->expression)->toBe('*/15 * * * *')
        ->and($events['videocore:sync-full']->expression)->toBe('30 2 * * *');

    config(['videocore.sync.interval_minutes' => 180]);
    expect(SyncSettings::incrementalCron())->toBe('0 */3 * * *');
});

it('snaps an interval that a cron step cannot fire evenly to the nearest allowed value', function (int $configured, int $snapped, string $cron): void {
    config(['videocore.sync.interval_minutes' => $configured]);

    expect(SyncSettings::intervalMinutes())->toBe($snapped)
        ->and(SyncSettings::configuredIntervalMinutes())->toBe(min(1440, max(1, $configured)))
        ->and(SyncSettings::incrementalCron())->toBe($cron);
})->with([
    'divides 60' => [15, 15, '*/15 * * * *'],
    'seven' => [7, 6, '*/6 * * * *'],
    'tie goes to the shorter' => [8, 6, '*/6 * * * *'],
    'twenty five' => [25, 20, '*/20 * * * *'],
    'just over an hour' => [61, 60, '0 */1 * * *'],
    'ninety' => [90, 60, '0 */1 * * *'],
    'just over ninety' => [91, 120, '0 */2 * * *'],
    'five hours' => [300, 240, '0 */4 * * *'],
    'zero' => [0, 1, '*/1 * * * *'],
    'above a day' => [5000, 1440, '0 */24 * * *'],
]);

it('does nothing while the package is not configured', function (): void {
    config(['videocore.url' => null, 'videocore.api_key' => null]);
    $schedule = new Schedule;
    (new SyncIncrementalTask)->schedule($schedule);
    (new SyncPollTask)->schedule($schedule);
    (new SyncFullTask)->schedule($schedule);

    foreach ($schedule->events() as $event) {
        expect($event->filtersPass(app()))->toBeFalse();
    }

    Fixtures::configure();

    foreach ($schedule->events() as $event) {
        expect($event->filtersPass(app()))->toBeTrue();
    }
});

it('runs the sync command and exits 0, then 1 with a clear message when it cannot run', function (): void {
    $fake = syncSurfaceApi();
    $fake->seedVideo(['title' => 'One', 'updated_at' => '2026-11-22T10:00:00Z']);

    $this->artisan('videocore:sync')->assertExitCode(0);
    expect(VideoCoreVideo::query()->count())->toBe(1);

    $fake->failNextAsNotConfigured();
    $this->artisan('videocore:sync')->expectsOutputToContain(__('videocore::sync.failure.not_configured'))->assertExitCode(1);

    $fake->failNextWithReason(Reason::ApiKeyInvalid);
    $this->artisan('videocore:sync')->expectsOutputToContain(__('videocore::sync.failure.key_refused'))->assertExitCode(1);

    expect(VideoCoreVideo::query()->count())->toBe(1);
});

it('supports --full and --video and refuses both together', function (): void {
    $fake = syncSurfaceApi();
    $video = $fake->seedVideo(['title' => 'Single', 'updated_at' => '2026-11-22T10:00:00Z']);

    $this->artisan('videocore:sync', ['--video' => $video->id])->assertExitCode(0);
    expect(VideoCoreVideo::query()->where('video_id', $video->id)->exists())->toBeTrue();

    $this->artisan('videocore:sync', ['--full' => true])->assertExitCode(0);
    $this->artisan('videocore:sync', ['--full' => true, '--video' => $video->id])->assertExitCode(2);
});

it('runs the poll command quietly when nothing is in progress', function (): void {
    $fake = syncSurfaceApi();

    $this->artisan('videocore:sync-poll')->assertExitCode(0);

    $fake->assertNothingCalled();
});

it('runs an incremental sync from the admin route for a user who may manage videos', function (): void {
    $fake = syncSurfaceApi();
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);

    $this->actingAs(Fixtures::admin())
        ->from(route('admin.videocore.connection'))
        ->post(route('admin.videocore.sync.run'))
        ->assertRedirect(route('admin.videocore.connection'))
        ->assertSessionHas('videocore_status');

    expect(VideoCoreVideo::query()->count())->toBe(1);
});

it('reports a failed admin sync as an error message', function (): void {
    syncSurfaceApi()->failNextAsUnavailable();

    $this->actingAs(Fixtures::admin())
        ->post(route('admin.videocore.sync.run'))
        ->assertSessionHas('videocore_error', __('videocore::sync.failure.unreachable'));
});

it('dispatches the sync on a real queue instead of running it in the request', function (): void {
    Queue::fake();
    config(['queue.default' => 'redis']);
    $fake = syncSurfaceApi();

    $this->actingAs(Fixtures::admin())
        ->post(route('admin.videocore.sync.run'))
        ->assertSessionHas('videocore_notice');

    Queue::assertPushed(RunSyncJob::class);
    $fake->assertNothingCalled();
});

it('refuses the admin route without videocore_manage and for guests', function (): void {
    $fake = syncSurfaceApi();

    $this->actingAs(Fixtures::admin(manage: false))->post(route('admin.videocore.sync.run'))->assertForbidden();
    auth()->logout();
    Route::get('login', static fn (): string => 'login')->name('login');
    Route::getRoutes()->refreshNameLookups();
    $this->post(route('admin.videocore.sync.run'))->assertRedirect();

    $fake->assertNothingCalled();
    expect(Route::getRoutes()->getByName('admin.videocore.sync.run')->gatherMiddleware())->toContain('web');
});

it('renders the status partial with the last sync, the counts and the last error', function (): void {
    $store = app(SyncStateStore::class);
    $store->update([
        'last_success_at' => CarbonImmutable::parse('2026-11-22T11:55:00Z'),
        'counts' => ['created' => 1234, 'updated' => 2, 'tombstones' => 3],
        'last_error' => 'unreachable (Illuminate\\Http\\Client\\ConnectionException)',
        'last_error_at' => CarbonImmutable::parse('2026-11-22T11:58:00Z'),
    ]);

    $html = view('videocore::admin.sync.status')->render();

    expect($html)->toContain(__('videocore::sync.status.title'))
        ->toContain('1 234')
        ->toContain('unreachable (Illuminate')
        ->not->toContain('sk_');
});

it('reports the doctor states of the sync freshness check', function (?CarbonImmutable $lastSuccess, CheckStatus $expected): void {
    Fixtures::configure();

    if ($lastSuccess instanceof CarbonImmutable) {
        app(SyncStateStore::class)->update(['last_success_at' => $lastSuccess, 'last_error' => 'api_error (server_error, HTTP 500)']);
    }

    $result = app(SyncFreshnessCheck::class)->run(app(DoctorContext::class));

    expect($result->status)->toBe($expected);

    if ($lastSuccess instanceof CarbonImmutable) {
        expect($result->detail)->toContain('api_error (server_error, HTTP 500)');
    }
})->with([
    'never' => [null, CheckStatus::Fail],
    'fresh' => [fn () => CarbonImmutable::parse('2026-11-22T11:58:00Z'), CheckStatus::Ok],
    'older than three intervals' => [fn () => CarbonImmutable::parse('2026-11-22T11:40:00Z'), CheckStatus::Warn],
    'older than a day' => [fn () => CarbonImmutable::parse('2026-11-21T11:00:00Z'), CheckStatus::Fail],
]);

it('skips the doctor check while the package is not configured', function (): void {
    config(['videocore.url' => null, 'videocore.api_key' => null]);

    expect(app(SyncFreshnessCheck::class)->run(app(DoctorContext::class))->status)->toBe(CheckStatus::Skip);
});
