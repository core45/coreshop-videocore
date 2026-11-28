<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Uploads\UploadCompletedThrottle;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();

    $this->api = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->api);
    $this->admin = VideoCoreFixtures::admin();
});

it('confirms the video with the API, updates the mirror and answers the redirect', function (): void {
    $video = $this->api->seedVideo(['state' => 'validating', 'title' => 'Uploaded lesson']);
    $accountId = FakeVideoCoreApi::defaultAccountData()['account']['id'];

    $expected = Route::has('admin.videocore.library.show')
        ? route('admin.videocore.library.show', ['video' => $video->id], absolute: false)
        : route('admin.videocore.connection', absolute: false);

    $this->actingAs($this->admin)
        ->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])
        ->assertOk()
        ->assertJsonPath('video_id', $video->id)
        ->assertJsonPath('redirect', $expected);

    $row = VideoCoreVideo::query()->where('account_id', $accountId)->where('video_id', $video->id)->first();

    expect($row)->not->toBeNull()
        ->and($row->title)->toBe('Uploaded lesson');
    $this->api->assertCalled('getVideo', 1);
});

it('refuses an id that is not a canonical uuid before calling the API', function (string $id): void {
    $this->actingAs($this->admin)
        ->postJson(route('videocore.api.uploads.completed'), ['video_id' => $id])
        ->assertUnprocessable();

    $this->api->assertNothingCalled();
    expect(VideoCoreVideo::query()->count())->toBe(0);
})->with([
    'text' => ['not-a-uuid'],
    'upper case' => ['0198C7A2-0000-7000-8000-000000000001'],
    'path' => ['../0198c7a2-0000-7000-8000-000000000001'],
]);

it('answers 404 for a video the API does not know and writes nothing to the mirror', function (): void {
    $this->actingAs($this->admin)
        ->postJson(route('videocore.api.uploads.completed'), ['video_id' => '0198c7a2-0000-7000-8000-0000000000ff'])
        ->assertNotFound()
        ->assertJsonPath('reason', 'video_not_found')
        ->assertJsonPath('message', __('videocore::uploads.reasons.video_not_found'));

    expect(VideoCoreVideo::query()->count())->toBe(0);
});

it('shows a translated message when VideoCore cannot be reached', function (): void {
    $video = $this->api->seedVideo(['state' => 'validating']);
    $this->api->failNextAsUnavailable();

    $this->actingAs($this->admin)
        ->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])
        ->assertStatus(503)
        ->assertJsonPath('reason', 'unreachable');

    expect(VideoCoreVideo::query()->count())->toBe(0);
});

it('requires videocore_manage', function (): void {
    $video = $this->api->seedVideo(['state' => 'validating']);

    $this->actingAs(VideoCoreFixtures::admin(false))
        ->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])
        ->assertForbidden();
    $this->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])->assertForbidden();

    $this->api->assertNothingCalled();
});

it('stops an admin after the per-minute completed limit without calling the API again', function (): void {
    config(['videocore.uploads.completed_per_minute' => 3]);
    $video = $this->api->seedVideo(['state' => 'validating']);

    for ($i = 0; $i < 3; $i++) {
        $this->actingAs($this->admin)->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])->assertOk();
    }

    $this->actingAs($this->admin)->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])
        ->assertStatus(429)
        ->assertJsonPath('reason', 'local_throttle')
        ->assertHeader('Retry-After');

    $this->api->assertCalled('getVideo', 3);
});

it('throttles each admin on their own and uses the default limit when unset', function (): void {
    $video = $this->api->seedVideo(['state' => 'validating']);
    $other = VideoCoreFixtures::admin();

    for ($i = 0; $i < UploadCompletedThrottle::DEFAULT_PER_MINUTE; $i++) {
        $this->actingAs($this->admin)->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])->assertOk();
    }

    $this->actingAs($this->admin)->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])->assertStatus(429);
    $this->actingAs($other)->postJson(route('videocore.api.uploads.completed'), ['video_id' => $video->id])->assertOk();
});
