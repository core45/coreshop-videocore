<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Sync\SyncFailure;
use Core45\VideoCore\Sync\SyncMode;
use Core45\VideoCore\Sync\SyncOutcome;
use Core45\VideoCore\Sync\SyncResult;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Sync\HidingListingApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

const SYNC_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-22T12:00:00Z'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function syncApi(): FakeVideoCoreApi
{
    Fixtures::configure();
    $fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $fake);

    return $fake;
}

function syncRun(SyncMode $mode = SyncMode::Incremental, ?int $budget = null): SyncResult
{
    return app()->make(VideoSynchronizer::class)->run($mode, $budget);
}

function syncRow(string $videoId): ?VideoCoreVideo
{
    return VideoCoreVideo::query()->where('video_id', $videoId)->first();
}

function syncWatermark(): ?string
{
    return app(SyncStateStore::class)->snapshot()->watermark?->toIso8601ZuluString();
}

it('fills an empty mirror on the first run and stores the watermark from the server timestamps', function (): void {
    $fake = syncApi();
    $fake->seedVideo(['title' => 'First', 'updated_at' => '2026-11-22T10:00:00Z']);
    $fake->seedVideo(['title' => 'Second', 'updated_at' => '2026-11-22T10:05:00Z']);

    $result = syncRun();

    $snapshot = app(SyncStateStore::class)->snapshot();

    expect($result->outcome)->toBe(SyncOutcome::Completed)
        ->and($result->counts->created)->toBe(2)
        ->and(VideoCoreVideo::query()->count())->toBe(2)
        ->and(syncWatermark())->toBe('2026-11-22T10:05:00Z')
        ->and($snapshot->accountId)->toBe(SYNC_ACCOUNT)
        ->and($snapshot->lastSuccessAt?->toIso8601ZuluString())->toBe('2026-11-22T12:00:00Z')
        ->and($snapshot->lastFullAt)->not->toBeNull()
        ->and($snapshot->lastError)->toBeNull();
});

it('picks up a title change, a new rule, a state change and a deletion on the next run', function (): void {
    $fake = syncApi();
    $title = $fake->seedVideo(['title' => 'Old title', 'updated_at' => '2026-11-22T10:00:00Z']);
    $rule = $fake->seedVideo(['updated_at' => '2026-11-22T10:01:00Z']);
    $state = $fake->seedVideo(['updated_at' => '2026-11-22T10:02:00Z']);
    $gone = $fake->seedVideo(['updated_at' => '2026-11-22T10:03:00Z']);
    syncRun();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-22T12:10:00Z'));
    $fake->updateVideo($title->id, ['title' => 'New title']);
    $fake->addEmbedRule($rule->id, 'https://shop.example');
    $fake->archiveVideo($state->id);
    $fake->deleteVideo($gone->id);

    $result = syncRun();

    expect($result->outcome)->toBe(SyncOutcome::Completed)
        ->and(syncRow($title->id)?->title)->toBe('New title')
        ->and(syncRow($rule->id)?->embed_rules)->toHaveCount(1)
        ->and(syncRow($state->id)?->state_code)->toBe('archived')
        ->and(syncRow($gone->id)?->deleted_at_remote)->not->toBeNull()
        ->and($result->counts->tombstones)->toBe(1)
        ->and(syncWatermark())->toBe('2026-11-22T12:10:00Z');
});

it('asks for updated_since the watermark minus the contract overlap, never below 300 seconds', function (): void {
    config(['videocore.sync.overlap_seconds' => 10]);
    $fake = syncApi();
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);
    syncRun();

    syncRun();

    $calls = $fake->calls('listVideos');
    $since = $calls[array_key_last($calls)]['arguments']['updatedSince'];

    expect($since->utc()->toIso8601ZuluString())->toBe('2026-11-22T09:55:00Z');
});

it('never lets the overlap overwrite newer local data', function (): void {
    $fake = syncApi();
    $video = $fake->seedVideo(['title' => 'Server title', 'updated_at' => '2026-11-22T10:00:00Z']);
    syncRun();
    VideoCoreVideo::query()->where('video_id', $video->id)->update(['title' => 'Newer local', 'remote_updated_at' => '2026-11-22 11:00:00']);

    $result = syncRun();

    expect(syncRow($video->id)?->title)->toBe('Newer local')
        ->and($result->counts->ignored)->toBe(1)
        ->and(syncWatermark())->toBe('2026-11-22T10:00:00Z');
});

it('is harmless when the same rows are seen again', function (): void {
    $fake = syncApi();
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);

    syncRun();
    syncRun();
    syncRun();

    expect(VideoCoreVideo::query()->count())->toBe(1);
});

it('resumes safely after a run that stopped early and loses no range', function (): void {
    $fake = syncApi();
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);
    syncRun();

    foreach (range(0, 149) as $second) {
        $fake->seedVideo(['updated_at' => CarbonImmutable::parse('2026-11-22T11:00:00Z')->addSeconds($second)->toIso8601ZuluString()]);
    }

    $partial = syncRun(SyncMode::Incremental, 0);

    expect($partial->outcome)->toBe(SyncOutcome::Partial)
        ->and($partial->exitCode())->toBe(2)
        ->and(VideoCoreVideo::query()->count())->toBe(100)
        ->and(syncWatermark())->toBe('2026-11-22T11:01:38Z');

    $resumed = syncRun();

    expect($resumed->outcome)->toBe(SyncOutcome::Completed)
        ->and(VideoCoreVideo::query()->count())->toBe(151)
        ->and(syncWatermark())->toBe('2026-11-22T11:02:29Z');
});

it('does not advance the watermark when a run fails', function (): void {
    $fake = syncApi();
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);
    syncRun();
    $fake->seedVideo(['updated_at' => '2026-11-22T11:00:00Z']);
    $fake->failNextAsUnavailable();

    $result = syncRun();

    expect($result->outcome)->toBe(SyncOutcome::Failed)
        ->and(syncWatermark())->toBe('2026-11-22T10:00:00Z')
        ->and(app(SyncStateStore::class)->snapshot()->lastError)->toStartWith('unreachable');
});

it('treats a local row the full scan did not return as a candidate and confirms each outcome', function (): void {
    $fake = syncApi();
    $deleted = $fake->seedVideo(['state' => 'deleted', 'updated_at' => '2026-11-22T10:00:00Z']);
    $hidden = $fake->seedVideo(['title' => 'Fresh title', 'updated_at' => '2026-11-22T10:00:00Z']);
    $kept = $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);
    $leftAccount = '0198c7a2-0000-7000-8000-00000000dead';

    foreach ([$deleted->id, $hidden->id, $leftAccount] as $id) {
        VideoCoreVideo::factory()->forAccount(SYNC_ACCOUNT)->create(['video_id' => $id, 'title' => 'Stale', 'remote_updated_at' => '2026-11-22 09:00:00']);
    }

    app()->instance(VideoCoreApi::class, new HidingListingApi($fake, [$hidden->id]));

    $result = syncRun(SyncMode::Full);

    expect($result->counts->candidates)->toBe(3)
        ->and($result->counts->confirmedDeleted)->toBe(1)
        ->and($result->counts->upserted)->toBe(1)
        ->and($result->counts->cleared)->toBe(1)
        ->and(syncRow($deleted->id)?->deleted_at_remote)->not->toBeNull()
        ->and(syncRow($hidden->id)?->title)->toBe('Fresh title')
        ->and(syncRow($hidden->id)?->deleted_at_remote)->toBeNull()
        ->and(syncRow($leftAccount))->toBeNull()
        ->and(syncRow($kept->id))->not->toBeNull()
        ->and($fake->calls('getVideo'))->toHaveCount(3);
});

it('bounds the confirmations per full run and carries the rest over', function (): void {
    config(['videocore.sync.full_confirm_limit' => 2]);
    syncApi();

    foreach (range(1, 5) as $number) {
        VideoCoreVideo::factory()->forAccount(SYNC_ACCOUNT)->create(['video_id' => '0198c7a2-0000-7000-8000-00000000000'.$number]);
    }

    $first = syncRun(SyncMode::Full);
    $second = syncRun(SyncMode::Full);
    $third = syncRun(SyncMode::Full);

    expect([$first->counts->candidates, $first->counts->cleared, $first->counts->deferred])->toBe([5, 2, 3])
        ->and([$second->counts->candidates, $second->counts->cleared, $second->counts->deferred])->toBe([3, 2, 1])
        ->and([$third->counts->candidates, $third->counts->cleared, $third->counts->deferred])->toBe([1, 1, 0])
        ->and(VideoCoreVideo::query()->count())->toBe(0);
});

it('clears the old account and rebuilds when the account id changed, with one warning', function (): void {
    Log::spy();
    $fake = syncApi();
    $fake->seedVideo(['title' => 'New account video', 'updated_at' => '2026-11-22T10:00:00Z']);
    $old = '0198c7a2-0000-7000-8000-0000000000aa';
    VideoCoreVideo::factory()->forAccount($old)->count(2)->create();
    app(SyncStateStore::class)->update(['account_id' => $old, 'watermark' => CarbonImmutable::parse('2026-11-22T09:00:00Z')]);

    $result = syncRun();

    expect($result->accountChanged)->toBeTrue()
        ->and(VideoCoreVideo::query()->where('account_id', $old)->count())->toBe(0)
        ->and(VideoCoreVideo::query()->where('account_id', SYNC_ACCOUNT)->count())->toBe(1)
        ->and(app(SyncStateStore::class)->snapshot()->accountId)->toBe(SYNC_ACCOUNT)
        ->and(syncWatermark())->toBe('2026-11-22T10:00:00Z');

    Log::shouldHaveReceived('warning')->once();
});

it('ends cleanly and leaves the mirror untouched on every failure that precedes the scan', function (Closure $arrange, SyncFailure $failure, SyncOutcome $outcome, int $exitCode): void {
    $fake = syncApi();
    $fake->seedVideo(['title' => 'Server', 'updated_at' => '2026-11-22T10:00:00Z']);
    VideoCoreVideo::factory()->forAccount(SYNC_ACCOUNT)->create(['video_id' => '0198c7a2-0000-7000-8000-000000000099', 'title' => 'Local']);
    $before = VideoCoreVideo::query()->orderBy('id')->get()->toArray();
    $arrange($fake);

    $result = syncRun();

    expect($result->outcome)->toBe($outcome)
        ->and($result->failure)->toBe($failure)
        ->and($result->exitCode())->toBe($exitCode)
        ->and(VideoCoreVideo::query()->orderBy('id')->get()->toArray())->toBe($before)
        ->and(app(SyncStateStore::class)->snapshot()->lastError)->toStartWith($failure->value);
})->with([
    'not configured' => [fn (FakeVideoCoreApi $fake) => $fake->failNextAsNotConfigured(), SyncFailure::NotConfigured, SyncOutcome::Failed, 1],
    'key invalid' => [fn (FakeVideoCoreApi $fake) => $fake->failNextWithReason(Reason::ApiKeyInvalid), SyncFailure::KeyRefused, SyncOutcome::Failed, 1],
    'key revoked' => [fn (FakeVideoCoreApi $fake) => $fake->failNextWithReason(Reason::ApiKeyRevoked), SyncFailure::KeyRefused, SyncOutcome::Failed, 1],
    'account suspended' => [fn (FakeVideoCoreApi $fake) => $fake->failNextWithReason(Reason::AccountSuspended), SyncFailure::AccountSuspended, SyncOutcome::Failed, 1],
    'unreachable' => [fn (FakeVideoCoreApi $fake) => $fake->failNextAsUnavailable(), SyncFailure::Unreachable, SyncOutcome::Failed, 1],
    'rate limited' => [fn (FakeVideoCoreApi $fake) => $fake->failNextWithReason(Reason::RateLimited, retryAfterSeconds: 30), SyncFailure::RateLimited, SyncOutcome::Partial, 2],
]);

it('stops early on a long Retry-After and reports it instead of sleeping', function (): void {
    $fake = syncApi();
    $fake->failNextWithReason(Reason::RateLimited, retryAfterSeconds: 45);

    $result = syncRun();

    expect($result->outcome)->toBe(SyncOutcome::Partial)
        ->and($result->retryAfterSeconds)->toBe(45);
});

it('skips a run while another one holds the lock', function (): void {
    $fake = syncApi();
    $lock = Cache::lock(VideoSynchronizer::LOCK, 60);
    $lock->get();

    $result = syncRun();
    $lock->release();

    expect($result->outcome)->toBe(SyncOutcome::Skipped);
    $fake->assertNothingCalled();
});

it('polls only validating, queued and processing videos and never uploading', function (): void {
    $fake = syncApi();
    $later = '2026-11-22T11:30:00Z';

    foreach (['validating', 'queued', 'processing', 'uploading', 'ready'] as $state) {
        $video = $fake->seedVideo(['state' => $state, 'updated_at' => $later]);
        VideoCoreVideo::factory()->forAccount(SYNC_ACCOUNT)->inState($state)->create(['video_id' => $video->id, 'remote_updated_at' => '2026-11-22 10:00:00']);
    }

    $result = app(VideoSynchronizer::class)->pollTransitional();

    expect($result->counts->polled)->toBe(3)
        ->and($fake->calls('getVideo'))->toHaveCount(3)
        ->and(VideoCoreVideo::query()->where('remote_updated_at', '2026-11-22 11:30:00')->count())->toBe(3);
});

it('bounds each poll run and polls the least recently read rows first', function (): void {
    config(['videocore.sync.poll_limit' => 2]);
    $fake = syncApi();

    foreach (range(1, 3) as $number) {
        $video = $fake->seedVideo(['state' => 'processing', 'updated_at' => '2026-11-22T11:30:00Z']);
        VideoCoreVideo::factory()->forAccount(SYNC_ACCOUNT)->inState('processing')->create([
            'video_id' => $video->id,
            'remote_updated_at' => '2026-11-22 10:00:00',
            'synced_at' => '2026-11-22 10:0'.$number.':00',
        ]);
    }

    $first = app(VideoSynchronizer::class)->pollTransitional();
    $second = app(VideoSynchronizer::class)->pollTransitional();

    expect($first->counts->polled)->toBe(2)
        ->and($second->counts->polled)->toBe(2)
        ->and(array_column($fake->calls('getVideo'), 'arguments'))->toHaveCount(4);
});

it('makes no request when nothing is transitional', function (): void {
    $fake = syncApi();
    VideoCoreVideo::factory()->forAccount(SYNC_ACCOUNT)->create();

    $result = app(VideoSynchronizer::class)->pollTransitional();

    expect($result->outcome)->toBe(SyncOutcome::Completed);
    $fake->assertNothingCalled();
});

it('re-reads one video, tombstones a deleted one and drops one that left the account', function (): void {
    $fake = syncApi();
    $live = $fake->seedVideo(['title' => 'Live', 'updated_at' => '2026-11-22T10:00:00Z']);
    $deleted = $fake->seedVideo(['state' => 'deleted', 'updated_at' => '2026-11-22T10:00:00Z']);
    $missing = '0198c7a2-0000-7000-8000-000000000077';
    VideoCoreVideo::factory()->forAccount(SYNC_ACCOUNT)->create(['video_id' => $deleted->id, 'remote_updated_at' => '2026-11-22 09:00:00']);
    VideoCoreVideo::factory()->forAccount(SYNC_ACCOUNT)->create(['video_id' => $missing]);

    $sync = app(VideoSynchronizer::class);
    $sync->syncVideo($live->id);
    $sync->syncVideo($deleted->id);
    $sync->syncVideo($missing);

    expect(syncRow($live->id)?->title)->toBe('Live')
        ->and(syncRow($deleted->id)?->deleted_at_remote)->not->toBeNull()
        ->and(syncRow($missing))->toBeNull();
});

it('stores no poster or signed URL anywhere', function (): void {
    $fake = syncApi();
    $fake->seedVideo(['updated_at' => '2026-11-22T10:00:00Z']);
    syncRun();
    syncRun(SyncMode::Full);

    $stored = json_encode([
        VideoCoreVideo::query()->get()->toArray(),
        app(SyncStateStore::class)->snapshot(),
    ], JSON_THROW_ON_ERROR);
    $columns = array_merge(Schema::getColumnListing('videocore_videos'), Schema::getColumnListing(SyncStateStore::TABLE));

    expect($stored)->not->toContain('vc_sig')->not->toContain('X-Amz')->not->toContain('http')
        ->and(array_filter($columns, static fn (string $column): bool => str_contains($column, 'url') || str_starts_with($column, 'poster')))->toBe([]);
    $fake->assertNotCalled('posterUrl');
});

it('records the synchronised account durably, bound to the configured key, so a cache clear forgets nothing', function (): void {
    syncApi();
    config(['videocore.api_key' => 'sk_sync_key']);

    syncRun();
    Cache::flush();

    expect(CurrentAccount::lastKnown())->toBe(SYNC_ACCOUNT);

    config(['videocore.api_key' => 'sk_other_key']);

    expect(CurrentAccount::lastKnown())->toBeNull();
});
