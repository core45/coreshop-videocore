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
 * Failing paths of the "Allowed websites" actions, driven by the fake's own contract rules.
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

function failureRulesUser(): User
{
    VideoCoreFixtures::grantAdminPermissions();

    return User::query()->create(['name' => 'Staff', 'email' => 'staff-'.uniqid().'@example.test']);
}

function failureRulesVideo(FakeVideoCoreApi $fake, string $state = 'ready'): Video
{
    return $fake->seedVideo(['title' => 'Lesson one', 'state' => $state]);
}

it('refuses to add a rule to a deleted or unknown video with the translated message', function (string $state, string $key): void {
    $video = failureRulesVideo($this->fake, $state);
    $id = $state === 'unknown' ? '0198c7a2-0000-7000-8000-00000000dead' : $video->id;

    $this->actingAs(failureRulesUser())
        ->post(route('admin.videocore.videos.rules.store', ['video' => $id]), ['origin' => 'https://shop.example.test', 'path_mode' => 'off'])
        ->assertRedirect()
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.'.$key));
})->with([
    'deleted' => ['deleted', 'already_deleted'],
    'unknown' => ['unknown', 'video_not_found'],
]);

it('maps the server refusal of a bad origin to the origin field', function (): void {
    $video = failureRulesVideo($this->fake);

    $this->actingAs(failureRulesUser())
        ->post(route('admin.videocore.videos.rules.store', ['video' => $video->id]), ['origin' => 'https://*.shop.example.test', 'path_mode' => 'off'])
        ->assertSessionHasErrors(['origin' => __('videocore::videos.errors.invalid_origin')], null, 'rules');
    expect($this->fake->video($video->id)->embedRules)->toBe([]);
});

it('adds a rule only once when the origin is already there and the settings match', function (): void {
    $video = failureRulesVideo($this->fake);
    $this->fake->seedRule($video->id, 'https://Shop.Example.Test/');

    $this->actingAs(failureRulesUser())
        ->post(route('admin.videocore.videos.rules.store', ['video' => $video->id]), ['origin' => 'https://shop.example.test', 'path_mode' => 'off'])
        ->assertSessionMissing('videocore_error')
        ->assertSessionHas('videocore_status');
    expect($this->fake->video($video->id)->embedRules)->toHaveCount(1);
});

it('refuses to add a rule when the key may not write', function (): void {
    $this->fake->seedAccount(['api_key' => [
        'id' => '0198c7a2-0000-7000-8000-0000000000ee',
        'name' => 'Read only',
        'abilities' => ['account:read', 'videos:read'],
        'expires_at' => null,
    ]]);
    $video = failureRulesVideo($this->fake);

    $this->actingAs(failureRulesUser())
        ->post(route('admin.videocore.videos.rules.store', ['video' => $video->id]), ['origin' => 'https://shop.example.test', 'path_mode' => 'off'])
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.ability_missing'));
});

it('shows the refusals of removing a rule', function (): void {
    $deleted = failureRulesVideo($this->fake, 'deleted');
    $rule = '0198c7a2-0000-7000-8000-0000000000aa';
    $live = failureRulesVideo($this->fake);

    $this->actingAs(failureRulesUser())
        ->delete(route('admin.videocore.videos.rules.destroy', ['video' => $deleted->id, 'rule' => $rule]))
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.already_deleted'));
    $this->actingAs(failureRulesUser())
        ->delete(route('admin.videocore.videos.rules.destroy', ['video' => '0198c7a2-0000-7000-8000-00000000dead', 'rule' => $rule]))
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.video_not_found'));
    $this->actingAs(failureRulesUser())
        ->delete(route('admin.videocore.videos.rules.destroy', ['video' => $live->id, 'rule' => $rule]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.rule_removed'))
        ->assertSessionMissing('videocore_error');
});
