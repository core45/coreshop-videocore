<?php

declare(strict_types=1);

use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Attachment\AttachmentStatus;
use Core45\VideoCore\Attachment\VideoAttachment;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Library\LibraryRoutes;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const DURABLE_OWN = '0198c7a2-0000-7000-8000-0000000000aa';
const DURABLE_OLD = '0198c7a2-0000-7000-8000-0000000000bb';
const DURABLE_OWN_VIDEO = '0198c7a2-0000-7000-8000-000000000a01';

beforeEach(function (): void {
    LibraryRoutes::register();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    Cache::flush();
    DB::statement('PRAGMA defer_foreign_keys = ON');
    config(['videocore.url' => VideoCoreFixtures::URL, 'videocore.api_key' => 'sk_key_one']);
    app()->instance(VideoCoreApi::class, new FakeVideoCoreApi);

    VideoCoreVideo::factory()->forAccount(DURABLE_OWN)->create(['video_id' => DURABLE_OWN_VIDEO, 'title' => 'Current own video']);
    VideoCoreVideo::factory()->forAccount(DURABLE_OLD)->create(['video_id' => '0198c7a2-0000-7000-8000-000000000b01', 'title' => 'Old account video']);
});

function durableSurfaces(mixed $test): string
{
    $user = VideoCoreFixtures::admin(false);
    $params = ['draw' => 1, 'start' => 0, 'length' => 25];

    return $test->actingAs($user)->getJson(route('admin.videocore.library.data', $params))->assertOk()->getContent()
        .$test->getJson(route('videocore.api.picker.search'))->assertOk()->getContent();
}

it('still shows the current account after the cache is cleared, with the same key', function (): void {
    CurrentAccount::remember(DURABLE_OWN);
    Cache::flush();

    $content = durableSurfaces($this);

    expect($content)->toContain('Current own video')->not->toContain('Old account video')
        ->and(CurrentAccount::lastKnown())->toBe(DURABLE_OWN);
});

it('shows nothing of the old account once the key changed and nothing was confirmed yet', function (): void {
    CurrentAccount::remember(DURABLE_OLD);
    config(['videocore.api_key' => 'sk_key_two']);

    expect(durableSurfaces($this))->not->toContain('Old account video')->not->toContain('Current own video');

    Cache::flush();

    expect(durableSurfaces($this))->not->toContain('Old account video')->not->toContain('Current own video')
        ->and(CurrentAccount::lastKnown())->toBeNull();
});

it('shows the new account again after the API confirmed it under the new key', function (): void {
    CurrentAccount::remember(DURABLE_OLD);
    config(['videocore.api_key' => 'sk_key_two']);
    CurrentAccount::remember(DURABLE_OWN);
    Cache::flush();

    expect(durableSurfaces($this))->toContain('Current own video')->not->toContain('Old account video');
});

it('stores only a SHA-256 fingerprint of the key, never the key', function (): void {
    CurrentAccount::remember(DURABLE_OWN);

    $row = (array) DB::table(SyncStateStore::TABLE)->where('id', 1)->first();

    expect($row['known_account_id'])->toBe(DURABLE_OWN)
        ->and($row['known_key_fingerprint'])->toBe(hash('sha256', 'sk_key_one'))
        ->and(json_encode($row))->not->toContain('sk_key_one');
});

it('treats a removed key as unknown account', function (): void {
    CurrentAccount::remember(DURABLE_OLD);
    config(['videocore.api_key' => null]);

    expect(CurrentAccount::lastKnown())->toBeNull();
});

it('shows empty states without an error when no account was ever remembered', function (): void {
    $content = durableSurfaces($this);
    $page = $this->get(route('admin.videocore.library.show', ['video' => DURABLE_OWN_VIDEO]));

    expect($content)->not->toContain('Current own video')->not->toContain('Old account video')
        ->and($page->getStatusCode())->toBeLessThan(500);
});

it('refuses an attachment as an unknown video when the account is unknown, and accepts it once known', function (): void {
    $url = VideoCoreFixtures::URL.'/embed/'.DURABLE_OWN_VIDEO;
    $attachment = resolve(VideoAttachment::class);

    expect($attachment->normalize($url, AttachmentContext::public())->status)->toBe(AttachmentStatus::Refused);

    CurrentAccount::remember(DURABLE_OWN);
    Cache::flush();

    expect($attachment->normalize($url, AttachmentContext::public())->status)->not->toBe(AttachmentStatus::Refused);
});

it('survives a sync state table without the new columns', function (): void {
    DB::statement('ALTER TABLE videocore_sync_state DROP COLUMN known_key_fingerprint');
    DB::statement('ALTER TABLE videocore_sync_state DROP COLUMN known_account_id');

    CurrentAccount::remember(DURABLE_OWN);
    Cache::flush();

    expect(CurrentAccount::lastKnown())->toBeNull();
});
