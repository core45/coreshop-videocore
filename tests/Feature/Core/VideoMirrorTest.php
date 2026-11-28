<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Data\Tombstone;
use Core45\VideoCore\Data\Video;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Mirror\ApplyOutcome;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Core45\VideoCore\VideoCoreServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

const MIRROR_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000ff';
const MIRROR_OTHER_ACCOUNT = '0198c7a2-0000-7000-8000-0000000000aa';

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function mirrorVideo(array $overrides = []): Video
{
    return Video::fromArray(array_replace(Fixtures::fixture('video'), $overrides));
}

function mirrorTombstone(string $updatedAt, string $id = Fixtures::VIDEO_ID): Tombstone
{
    return Tombstone::fromArray(['id' => $id, 'state' => 'deleted', 'updated_at' => $updatedAt]);
}

it('creates and drops the table on SQLite', function (): void {
    $migration = require VideoCoreServiceProvider::migrationsPath().'/2026_11_22_110000_create_videocore_videos_table.php';

    expect(Schema::hasTable('videocore_videos'))->toBeTrue()
        ->and(Schema::hasColumns('videocore_videos', ['account_id', 'video_id', 'state', 'embed_rules', 'remote_updated_at', 'deleted_at_remote', 'synced_at']))->toBeTrue()
        ->and(Schema::hasColumn('videocore_videos', 'poster_url'))->toBeFalse();

    $migration->down();
    expect(Schema::hasTable('videocore_videos'))->toBeFalse();

    $migration->up();
    expect(Schema::hasTable('videocore_videos'))->toBeTrue();
});

it('stores a full item with numeric values and the rules as the contract returns them', function (): void {
    $outcome = VideoMirror::forAccount(MIRROR_ACCOUNT)->applyItem(mirrorVideo());

    $row = VideoCoreVideo::query()->firstOrFail();

    expect($outcome)->toBe(ApplyOutcome::Created)
        ->and($row->account_id)->toBe(MIRROR_ACCOUNT)
        ->and($row->video_id)->toBe(Fixtures::VIDEO_ID)
        ->and($row->title)->toBe('Lesson 1: Breath')
        ->and($row->state)->toBe(VideoState::Ready)
        ->and($row->duration_seconds)->toBe(1834.24)
        ->and($row->source_bytes)->toBe(2147483648)
        ->and($row->width)->toBe(1920)
        ->and($row->has_poster)->toBeTrue()
        ->and($row->embed_enabled)->toBeTrue()
        ->and($row->require_signed_embed)->toBeFalse()
        ->and($row->embed_rules)->toBe([[
            'id' => '0198c7a2-0000-7000-8000-0000000000a1',
            'origin' => 'https://shop.example',
            'path_mode' => 'off',
            'path_rule' => null,
            'created_at' => '2026-11-22T10:00:00Z',
        ]])
        ->and($row->rules()[0]->origin)->toBe('https://shop.example')
        ->and($row->isTombstone())->toBeFalse();
});

it('keeps null duration, dimensions and source size of a video that is not published yet', function (): void {
    VideoMirror::forAccount(MIRROR_ACCOUNT)->applyItem(mirrorVideo([
        'state' => 'uploading', 'duration_seconds' => null, 'width' => null, 'height' => null, 'source_bytes' => null,
    ]));

    $row = VideoCoreVideo::query()->firstOrFail();

    expect($row->duration_seconds)->toBeNull()
        ->and($row->source_bytes)->toBeNull()
        ->and($row->width)->toBeNull()
        ->and($row->height)->toBeNull();
});

it('applies a newer item, applies an equal one and ignores an older one', function (): void {
    $mirror = VideoMirror::forAccount(MIRROR_ACCOUNT);
    $mirror->applyItem(mirrorVideo(['title' => 'First', 'updated_at' => '2026-11-22T10:00:00Z']));

    $newer = $mirror->applyItem(mirrorVideo(['title' => 'Newer', 'updated_at' => '2026-11-22T10:00:01Z']));
    $equal = $mirror->applyItem(mirrorVideo(['title' => 'Equal', 'updated_at' => '2026-11-22T10:00:01Z']));
    $older = $mirror->applyItem(mirrorVideo(['title' => 'Older', 'updated_at' => '2026-11-22T10:00:00Z']));

    expect([$newer, $equal, $older])->toBe([ApplyOutcome::Updated, ApplyOutcome::Updated, ApplyOutcome::Ignored])
        ->and($mirror->find(Fixtures::VIDEO_ID)?->title)->toBe('Equal')
        ->and(VideoCoreVideo::query()->count())->toBe(1);
});

it('replaces the stored rules with the item rules', function (): void {
    $mirror = VideoMirror::forAccount(MIRROR_ACCOUNT);
    $mirror->applyItem(mirrorVideo(['updated_at' => '2026-11-22T10:00:00Z']));
    $mirror->applyItem(mirrorVideo(['updated_at' => '2026-11-22T10:05:00Z', 'embed_rules' => []]));

    expect($mirror->find(Fixtures::VIDEO_ID)?->embed_rules)->toBe([]);
});

it('compares timestamps in UTC whatever the application time zone is', function (): void {
    config(['app.timezone' => 'America/Los_Angeles']);
    date_default_timezone_set('America/Los_Angeles');

    try {
        $mirror = VideoMirror::forAccount(MIRROR_ACCOUNT);
        $mirror->applyItem(mirrorVideo(['title' => 'Stored', 'updated_at' => '2026-11-22T10:00:00Z']));

        $older = $mirror->applyItem(mirrorVideo(['title' => 'Stale', 'updated_at' => '2026-11-22T09:59:59Z']));
        $stored = $mirror->find(Fixtures::VIDEO_ID);

        expect($older)->toBe(ApplyOutcome::Ignored)
            ->and($stored?->remote_updated_at->toIso8601ZuluString())->toBe('2026-11-22T10:00:00Z')
            ->and($stored?->getRawOriginal('remote_updated_at'))->toBe('2026-11-22 10:00:00');
    } finally {
        date_default_timezone_set('Europe/Warsaw');
    }
});

it('keeps the row for a tombstone, flags it and drops poster and source', function (): void {
    $mirror = VideoMirror::forAccount(MIRROR_ACCOUNT);
    $mirror->applyItem(mirrorVideo(['title' => 'Kept title', 'updated_at' => '2026-11-22T10:00:00Z']));

    $outcome = $mirror->applyTombstone(mirrorTombstone('2026-11-22T10:05:00Z'));
    $row = $mirror->find(Fixtures::VIDEO_ID);

    expect($outcome)->toBe(ApplyOutcome::Updated)
        ->and($row?->isTombstone())->toBeTrue()
        ->and($row?->state)->toBe(VideoState::Deleted)
        ->and($row?->title)->toBe('Kept title')
        ->and($row?->has_poster)->toBeFalse()
        ->and($row?->source_bytes)->toBeNull()
        ->and($row?->deleted_at_remote?->toIso8601ZuluString())->toBe('2026-11-22T10:05:00Z')
        ->and(VideoCoreVideo::query()->count())->toBe(1);
});

it('ignores a tombstone older than the stored row', function (): void {
    $mirror = VideoMirror::forAccount(MIRROR_ACCOUNT);
    $mirror->applyItem(mirrorVideo(['updated_at' => '2026-11-22T10:00:00Z']));

    expect($mirror->applyTombstone(mirrorTombstone('2026-11-22T09:00:00Z')))->toBe(ApplyOutcome::Ignored)
        ->and($mirror->find(Fixtures::VIDEO_ID)?->isTombstone())->toBeFalse();
});

it('creates a minimal row for a tombstone of a video it has never seen', function (): void {
    $outcome = VideoMirror::forAccount(MIRROR_ACCOUNT)->applyTombstone(mirrorTombstone('2026-11-22T10:05:00Z'));
    $row = VideoCoreVideo::query()->firstOrFail();

    expect($outcome)->toBe(ApplyOutcome::Created)
        ->and($row->title)->toBeNull()
        ->and($row->isTombstone())->toBeTrue()
        ->and($row->embed_rules)->toBe([]);
});

it('does not revive a deleted video, even from a newer item', function (): void {
    $mirror = VideoMirror::forAccount(MIRROR_ACCOUNT);
    $mirror->applyItem(mirrorVideo(['updated_at' => '2026-11-22T10:00:00Z']));
    $mirror->applyTombstone(mirrorTombstone('2026-11-22T10:05:00Z'));

    $revive = $mirror->applyItem(mirrorVideo(['state' => 'ready', 'updated_at' => '2026-11-22T11:00:00Z']));

    expect($revive)->toBe(ApplyOutcome::Ignored)
        ->and($mirror->find(Fixtures::VIDEO_ID)?->isTombstone())->toBeTrue()
        ->and($mirror->find(Fixtures::VIDEO_ID)?->state)->toBe(VideoState::Deleted);
});

it('treats a full video in state deleted like a tombstone', function (): void {
    $mirror = VideoMirror::forAccount(MIRROR_ACCOUNT);
    $mirror->applyItem(mirrorVideo(['updated_at' => '2026-11-22T10:00:00Z']));

    $mirror->applyItem(mirrorVideo(['state' => 'deleted', 'has_poster' => false, 'source_bytes' => null, 'updated_at' => '2026-11-22T10:05:00Z']));

    expect($mirror->find(Fixtures::VIDEO_ID)?->isTombstone())->toBeTrue()
        ->and($mirror->find(Fixtures::VIDEO_ID)?->duration_seconds)->toBe(1834.24);
});

it('preserves a state code this client does not know', function (): void {
    VideoMirror::forAccount(MIRROR_ACCOUNT)->applyItem(mirrorVideo(['state' => 'transcoding_v2']));

    $row = VideoCoreVideo::query()->firstOrFail();

    expect($row->state)->toBe(VideoState::Unknown)
        ->and($row->state_code)->toBe('transcoding_v2')
        ->and($row->getRawOriginal('state'))->toBe('transcoding_v2');

    $row->title = 'Renamed after reading the state';
    $row->save();

    expect(VideoCoreVideo::query()->firstOrFail()->state_code)->toBe('transcoding_v2');
});

it('never mixes two accounts in one table', function (): void {
    $first = VideoMirror::forAccount(MIRROR_ACCOUNT);
    $second = VideoMirror::forAccount(MIRROR_OTHER_ACCOUNT);

    $first->applyItem(mirrorVideo(['title' => 'Account one', 'updated_at' => '2026-11-22T10:00:00Z']));
    $second->applyItem(mirrorVideo(['title' => 'Account two', 'updated_at' => '2026-11-22T09:00:00Z']));

    expect(VideoCoreVideo::query()->count())->toBe(2)
        ->and($first->find(Fixtures::VIDEO_ID)?->title)->toBe('Account one')
        ->and($second->find(Fixtures::VIDEO_ID)?->title)->toBe('Account two')
        ->and($first->findMany([Fixtures::VIDEO_ID]))->toHaveCount(1)
        ->and($first->query()->count())->toBe(1);

    $second->applyTombstone(mirrorTombstone('2026-11-22T10:30:00Z'));
    expect($first->find(Fixtures::VIDEO_ID)?->isTombstone())->toBeFalse();

    expect($first->clearAccount())->toBe(1)
        ->and($first->find(Fixtures::VIDEO_ID))->toBeNull()
        ->and($second->find(Fixtures::VIDEO_ID))->not->toBeNull();
});

it('forgets one video and purges the other accounts', function (): void {
    $first = VideoMirror::forAccount(MIRROR_ACCOUNT);
    $first->applyItem(mirrorVideo());
    VideoMirror::forAccount(MIRROR_OTHER_ACCOUNT)->applyItem(mirrorVideo());

    expect(VideoMirror::purgeOtherAccounts(MIRROR_ACCOUNT))->toBe(1)
        ->and(VideoCoreVideo::query()->count())->toBe(1)
        ->and($first->forget(Fixtures::VIDEO_ID))->toBe(1)
        ->and(VideoCoreVideo::query()->count())->toBe(0);
});

it('refuses a second row for the same account and video', function (): void {
    VideoCoreVideo::factory()->create(['account_id' => MIRROR_ACCOUNT, 'video_id' => Fixtures::VIDEO_ID]);

    expect(fn () => VideoCoreVideo::factory()->create(['account_id' => MIRROR_ACCOUNT, 'video_id' => Fixtures::VIDEO_ID]))
        ->toThrow(QueryException::class);
});

it('offers a factory with states for host tests', function (): void {
    $ready = VideoCoreVideo::factory()->create();
    $failed = VideoCoreVideo::factory()->inState(VideoState::Failed)->forAccount(MIRROR_OTHER_ACCOUNT)->create();
    $future = VideoCoreVideo::factory()->inState('hologram')->create();
    $gone = VideoCoreVideo::factory()->tombstone()->create();
    $fresh = VideoCoreVideo::factory()->unpublished()->create();

    expect($ready->fresh()?->state)->toBe(VideoState::Ready)
        ->and($failed->fresh()?->account_id)->toBe(MIRROR_OTHER_ACCOUNT)
        ->and($future->fresh()?->state_code)->toBe('hologram')
        ->and($gone->fresh()?->isTombstone())->toBeTrue()
        ->and($fresh->fresh()?->duration_seconds)->toBeNull()
        ->and(VideoCoreVideo::forAccount(MIRROR_ACCOUNT)->count())->toBe(4);
});
