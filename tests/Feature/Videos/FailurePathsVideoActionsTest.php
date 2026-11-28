<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Video;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * Failing paths of the admin video actions and rules, driven by the fake's own contract rules (a real
 * refusal of the state, not a queued failure): each shows the translated message and never a 500.
 */
beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();

    config([
        'videocore.url' => 'https://video.example.test',
        'videocore.api_key' => 'sk_super_secret_key_value',
        'videocore.embed_secret' => null,
        'videocore.origins' => ['https://shop.example.test'],
    ]);

    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
    app()->instance(VideoCoreAnalyticsApi::class, new FakeVideoCoreAnalyticsApi);
});

function failurePathUser(): User
{
    VideoCoreFixtures::grantAdminPermissions();

    return User::query()->create(['name' => 'Staff', 'email' => 'staff-'.uniqid().'@example.test']);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function failurePathVideo(FakeVideoCoreApi $fake, array $attributes = []): Video
{
    return $fake->seedVideo($attributes + ['title' => 'Lesson one']);
}

function failurePathMessage(string $key): string
{
    return __('videocore::videos.errors.'.$key);
}

it('shows the refusal of a reprocess that the contract defines', function (array $attributes, string $key): void {
    $video = failurePathVideo($this->fake, $attributes);

    $this->actingAs(failurePathUser())
        ->post(route('admin.videocore.videos.reprocess', ['video' => $video->id]))
        ->assertRedirect()
        ->assertSessionHas('videocore_error', failurePathMessage($key));
})->with([
    'not failed' => [[], 'video_not_failed'],
    'failed without a stored source' => [['state' => 'failed', 'source_bytes' => null], 'no_source'],
    'deleted' => [['state' => 'deleted'], 'already_deleted'],
]);

it('shows video_not_found for every action on an unknown video', function (string $method, string $route): void {
    $unknown = '0198c7a2-0000-7000-8000-00000000dead';

    $this->actingAs(failurePathUser())
        ->call($method, route($route, ['video' => $unknown]))
        ->assertRedirect()
        ->assertSessionHas('videocore_error', failurePathMessage('video_not_found'));
})->with([
    'reprocess' => ['POST', 'admin.videocore.videos.reprocess'],
    'archive' => ['POST', 'admin.videocore.videos.archive'],
    'delete' => ['DELETE', 'admin.videocore.videos.destroy'],
]);

it('refuses to archive a deleted video and treats an archived one as done', function (): void {
    $deleted = failurePathVideo($this->fake, ['state' => 'deleted']);
    $archived = failurePathVideo($this->fake, ['state' => 'archived']);

    $this->actingAs(failurePathUser())
        ->post(route('admin.videocore.videos.archive', ['video' => $deleted->id]))
        ->assertSessionHas('videocore_error', failurePathMessage('already_deleted'));
    $this->actingAs(failurePathUser())
        ->post(route('admin.videocore.videos.archive', ['video' => $archived->id]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.archive'))
        ->assertSessionMissing('videocore_error');
});

it('treats deleting an already deleted video as done', function (): void {
    $video = failurePathVideo($this->fake, ['state' => 'deleted']);

    $this->actingAs(failurePathUser())
        ->delete(route('admin.videocore.videos.destroy', ['video' => $video->id]))
        ->assertRedirect()
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.delete'))
        ->assertSessionMissing('videocore_error');
});

it('shows ability_missing when the key may not write', function (): void {
    $this->fake->seedAccount(['api_key' => [
        'id' => '0198c7a2-0000-7000-8000-0000000000ee',
        'name' => 'Read only',
        'abilities' => ['account:read', 'videos:read'],
        'expires_at' => null,
    ]]);
    $video = failurePathVideo($this->fake);

    $this->actingAs(failurePathUser())
        ->post(route('admin.videocore.videos.archive', ['video' => $video->id]))
        ->assertSessionHas('videocore_error', failurePathMessage('ability_missing'));
    $this->actingAs(failurePathUser())
        ->patch(route('admin.videocore.videos.details', ['video' => $video->id]), ['title' => 'New'])
        ->assertSessionHas('videocore_error', failurePathMessage('ability_missing'));
    expect($this->fake->video($video->id)->title)->toBe('Lesson one');
});

it('shows the refusal of a patch on a deleted video and of a protection switch without a signing secret', function (): void {
    config(['videocore.embed_secret' => 'vcsk_shop_secret']);
    $deleted = failurePathVideo($this->fake, ['state' => 'deleted']);
    $live = failurePathVideo($this->fake);

    $this->actingAs(failurePathUser())
        ->patch(route('admin.videocore.videos.details', ['video' => $deleted->id]), ['title' => 'Late'])
        ->assertSessionHas('videocore_error', failurePathMessage('already_deleted'));
    $this->actingAs(failurePathUser())
        ->patch(route('admin.videocore.videos.player', ['video' => $deleted->id]), ['sizing' => 'responsive', 'width' => '640', 'height' => '360'])
        ->assertSessionHas('videocore_error', failurePathMessage('already_deleted'));
    $this->actingAs(failurePathUser())
        ->patch(route('admin.videocore.videos.protection', ['video' => $live->id]), ['require_signed_embed' => '1'])
        ->assertSessionHas('videocore_error', failurePathMessage('signing_secret_missing'));
    expect($this->fake->video($live->id)->embed->requireSignedEmbed)->toBeFalse();
});

it('has a translated message for every refusal in every active language', function (string $key): void {
    foreach (['en', 'pl'] as $locale) {
        app()->setLocale($locale);

        expect(__('videocore::videos.errors.'.$key, ['seconds' => 5, 'reason' => 'x']))->not->toBe('videocore::videos.errors.'.$key);
    }
})->with(['video_not_found', 'already_deleted', 'video_not_failed', 'no_source', 'ability_missing', 'signing_secret_missing', 'embed_rule_not_found', 'invalid_origin']);
