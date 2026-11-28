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
use Core45\VideoCore\Tests\Feature\Sync\HidingListingApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-22T12:00:00Z'));
    Fixtures::configure();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('fails a listing that repeats a cursor instead of looping', function (): void {
    $fake = new FakeVideoCoreApi;
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);
    app()->instance(VideoCoreApi::class, new HidingListingApi($fake, [], 'same-cursor'));

    $result = app(VideoSynchronizer::class)->run(SyncMode::Full);

    expect($result->outcome)->toBe(SyncOutcome::Failed)
        ->and($result->failure)->toBe(SyncFailure::Paging)
        ->and($result->failureKey())->toBe('paging')
        ->and(__('videocore::sync.failure.paging'))->not->toBe('videocore::sync.failure.paging')
        ->and($result->detail)->toContain('repeated a cursor')
        ->and($fake->calls('listVideos'))->toHaveCount(2)
        ->and(app(SyncStateStore::class)->snapshot()->watermark)->toBeNull();
});

it('fails an empty page that still offers a next cursor', function (): void {
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, new HidingListingApi($fake, [], 'more'));

    $result = app(VideoSynchronizer::class)->run(SyncMode::Incremental);

    expect($result->outcome)->toBe(SyncOutcome::Failed)
        ->and($result->detail)->toContain('empty page');
});

it('stops at the page cap', function (): void {
    config(['videocore.sync.max_pages' => 2]);
    $fake = new FakeVideoCoreApi;

    for ($index = 0; $index < 350; $index++) {
        $fake->seedVideo(['updated_at' => CarbonImmutable::parse('2026-11-22T09:00:00Z')->addSeconds($index)->toIso8601ZuluString()]);
    }

    app()->instance(VideoCoreApi::class, $fake);

    $result = app(VideoSynchronizer::class)->run(SyncMode::Full);

    expect($result->outcome)->toBe(SyncOutcome::Failed)
        ->and($result->detail)->toContain('past 2 pages')
        ->and($fake->calls('listVideos'))->toHaveCount(2);
});

it('does not let a far-future updated_at freeze a row or move the watermark into the future', function (): void {
    $fake = new FakeVideoCoreApi;
    $bad = $fake->seedVideo(['title' => 'Bad', 'updated_at' => '9999-01-01T00:00:00Z']);
    app()->instance(VideoCoreApi::class, $fake);
    $sync = app(VideoSynchronizer::class);

    $sync->run();

    $watermark = app(SyncStateStore::class)->snapshot()->watermark;
    $row = VideoCoreVideo::query()->where('video_id', $bad->id)->firstOrFail();

    expect($watermark?->lte(CarbonImmutable::now()))->toBeTrue()
        ->and($row->remote_updated_at->lte(CarbonImmutable::now()))->toBeTrue();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-22T12:30:00Z'));
    $fake->updateVideo($bad->id, ['title' => 'Fixed']);
    $sync->run();

    expect(VideoCoreVideo::query()->where('video_id', $bad->id)->value('title'))->toBe('Fixed');
});
