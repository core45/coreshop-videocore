<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30T12:00:00Z'));
    Fixtures::configure();
    app()->setLocale('en');
    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * One synced video, then a backlog of 150 newer ones (two pages of 100).
 */
function seedBudgetBacklog(FakeVideoCoreApi $fake): void
{
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);
    app(VideoSynchronizer::class)->run();

    for ($index = 0; $index < 150; $index++) {
        $fake->seedVideo(['updated_at' => CarbonImmutable::parse('2026-11-22T11:00:00Z')->addMinutes($index * 10)->toIso8601ZuluString()]);
    }
}

it('stops the CLI sync on sync.max_seconds, keeps the progress and reports the time budget', function (): void {
    seedBudgetBacklog($this->fake);
    $before = app(SyncStateStore::class)->snapshot()->watermark;
    config(['videocore.sync.max_seconds' => 0]);

    $this->artisan('videocore:sync')
        ->expectsOutputToContain('Sync stopped early (the time budget ran out); it resumes next time.')
        ->assertExitCode(2);

    expect(app(SyncStateStore::class)->snapshot()->watermark?->gt($before))->toBeTrue()
        ->and(app(SyncStateStore::class)->snapshot()->lastError)->toBe('time_budget')
        ->and(VideoCoreVideo::query()->count())->toBeLessThan(151);
});

it('stops the full CLI sync on sync.max_seconds too', function (): void {
    seedBudgetBacklog($this->fake);
    config(['videocore.sync.max_seconds' => 0]);

    $this->artisan('videocore:sync --full')
        ->expectsOutputToContain('the time budget ran out')
        ->assertExitCode(2);
});

it('runs the CLI sync to the end within the default budget', function (): void {
    seedBudgetBacklog($this->fake);

    $this->artisan('videocore:sync')->assertExitCode(0);

    expect(VideoCoreVideo::query()->count())->toBe(151);
});

it('gives videocore:adopt the same time budget, so it stops instead of outliving the lock', function (): void {
    seedBudgetBacklog($this->fake);
    config(['videocore.sync.max_seconds' => 0]);

    $this->artisan('videocore:adopt')
        ->expectsOutputToContain('The sync stopped early, so the library is incomplete.')
        ->assertExitCode(2);

    expect(VideoCoreVideo::query()->count())->toBeLessThan(151);
});

it('keeps the sync lock alive longer than the time budget', function (?int $maxSeconds, int $lockAtLeast): void {
    config(['videocore.sync.max_seconds' => $maxSeconds]);

    expect(VideoSynchronizer::lockSeconds())->toBeGreaterThanOrEqual($lockAtLeast)
        ->toBeGreaterThan((int) config('videocore.sync.max_seconds', 1500));
})->with([
    'default' => [null, 1800],
    'raised budget' => [3600, 3900],
]);
