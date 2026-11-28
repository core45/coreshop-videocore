<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Sync\RunSyncJob;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\Cache;

it('runs the incremental sync to the end and leaves the sync lock free', function (): void {
    Fixtures::configure();
    app()->instance(VideoCoreApi::class, $fake = new FakeVideoCoreApi);
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);

    app()->call([new RunSyncJob, 'handle']);

    $lock = Cache::lock(VideoSynchronizer::LOCK, 5);

    expect(VideoCoreVideo::query()->count())->toBe(1)
        ->and($lock->get())->toBeTrue();
    $lock->release();
});

it('keeps the budget below the timeout and the timeout below the lock lifetime', function (): void {
    $attribute = (new ReflectionClass(RunSyncJob::class))->getAttributes(Timeout::class)[0]->newInstance();

    expect($attribute->timeout)->toBe(RunSyncJob::TIMEOUT_SECONDS)
        ->and(RunSyncJob::BUDGET_SECONDS)->toBeLessThan(RunSyncJob::TIMEOUT_SECONDS)
        ->and(RunSyncJob::TIMEOUT_SECONDS)->toBeLessThan(VideoSynchronizer::lockSeconds(RunSyncJob::BUDGET_SECONDS));
});
