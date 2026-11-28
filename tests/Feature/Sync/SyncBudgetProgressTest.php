<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Sync\SyncFailure;
use Core45\VideoCore\Sync\SyncMode;
use Core45\VideoCore\Sync\SyncOutcome;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30T12:00:00Z'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('keeps progress when a run stops on its time budget, so a backlog of several pages converges without losing a row or a tombstone', function (): void {
    Fixtures::configure();
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $fake);
    $sync = app()->make(VideoSynchronizer::class);

    $doomed = $fake->seedVideo(['title' => 'Doomed', 'updated_at' => '2026-11-22T10:00:00Z']);
    expect($sync->run()->outcome)->toBe(SyncOutcome::Completed);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30T12:10:00Z'));
    $backlog = [];
    $start = CarbonImmutable::parse('2026-11-22T11:00:00Z');

    for ($index = 0; $index < 250; $index++) {
        $backlog[] = $fake->seedVideo(['updated_at' => $start->addMinutes($index * 10)->toIso8601ZuluString()])->id;
    }

    $fake->deleteVideo($doomed->id);

    $store = app(SyncStateStore::class);
    $previous = $store->snapshot()->watermark;
    $runs = 0;

    do {
        $result = $sync->run(SyncMode::Incremental, 0);
        $runs++;
        $watermark = $store->snapshot()->watermark;

        expect($watermark?->gte($previous))->toBeTrue();
        $previous = $watermark;
    } while ($result->outcome === SyncOutcome::Partial && $runs < 10);

    expect($result->outcome)->toBe(SyncOutcome::Completed)
        ->and($runs)->toBeGreaterThanOrEqual(3)
        ->and(VideoCoreVideo::query()->whereIn('video_id', $backlog)->count())->toBe(250)
        ->and(VideoCoreVideo::query()->where('video_id', $doomed->id)->first()?->deleted_at_remote)->not->toBeNull();
});

it('reports a time budget stop as partial and still moves the watermark to what was applied', function (): void {
    Fixtures::configure();
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $fake);
    $sync = app()->make(VideoSynchronizer::class);
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);
    $sync->run();

    for ($index = 0; $index < 150; $index++) {
        $fake->seedVideo(['updated_at' => CarbonImmutable::parse('2026-11-22T11:00:00Z')->addMinutes($index * 10)->toIso8601ZuluString()]);
    }

    $result = $sync->run(SyncMode::Incremental, 0);
    $watermark = app(SyncStateStore::class)->snapshot()->watermark;

    expect($result->outcome)->toBe(SyncOutcome::Partial)
        ->and($result->failure)->toBe(SyncFailure::TimeBudget)
        ->and($watermark?->toIso8601ZuluString())->toBe('2026-11-23T03:20:00Z');
});
