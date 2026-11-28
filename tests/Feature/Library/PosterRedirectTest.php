<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\Library\LibraryRoutes;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    LibraryRoutes::register();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();

    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
    $this->account = FakeVideoCoreApi::defaultAccountData()['account']['id'];
});

function posterUser(array $permissions = ['videocore_access']): mixed
{
    if (! in_array('videocore_access', $permissions, true)) {
        return Shop::customer();
    }

    return VideoCoreFixtures::admin(in_array('videocore_manage', $permissions, true));
}

/**
 * A video in both the fake API and the mirror.
 *
 * @param  array<string, mixed>  $apiAttributes
 */
function posterSeed(mixed $test, array $apiAttributes = [], bool $mirrorHasPoster = true, ?string $mirrorAccount = null): string
{
    $video = $test->fake->seedVideo($apiAttributes);
    VideoCoreVideo::factory()->forAccount($mirrorAccount ?? $test->account)->create(['video_id' => $video->id, 'has_poster' => $mirrorHasPoster]);

    return $video->id;
}

it('answers a 302 to a fresh poster URL that is never cached', function (): void {
    $id = posterSeed($this, ['has_poster' => true]);

    $response = $this->actingAs(posterUser())->get(route('videocore.api.poster', $id));

    $response->assertStatus(302);
    expect($response->headers->get('Location'))->toStartWith('https://store.videocore.test/posters/'.$id)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $this->fake->assertCalled('posterUrl', 1);
});

it('answers a cacheable placeholder when the mirror says there is no poster, without calling the API for it', function (): void {
    $id = posterSeed($this, ['has_poster' => false], mirrorHasPoster: false);

    $response = $this->actingAs(posterUser())->get(route('videocore.api.poster', $id));

    $response->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    expect($response->getContent())->toContain('<svg')
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=60')->not->toContain('no-store');
    $this->fake->assertNotCalled('posterUrl');
});

it('answers the placeholder when the API refuses the poster', function (): void {
    $id = posterSeed($this, ['has_poster' => false], mirrorHasPoster: true);

    $this->actingAs(posterUser())->get(route('videocore.api.poster', $id))
        ->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    $this->fake->assertCalled('posterUrl', 1);
});

it('answers the placeholder when the API cannot be reached', function (): void {
    $id = posterSeed($this, ['has_poster' => true]);
    $this->fake->failNextAsUnavailable();

    $this->actingAs(posterUser())->get(route('videocore.api.poster', $id))
        ->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    $this->fake->assertNotCalled('posterUrl');
});

it('answers the placeholder for a deleted video', function (): void {
    $video = $this->fake->seedVideo(['has_poster' => true]);
    VideoCoreVideo::factory()->forAccount($this->account)->tombstone()->create(['video_id' => $video->id]);

    $this->actingAs(posterUser())->get(route('videocore.api.poster', $video->id))
        ->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    $this->fake->assertNotCalled('posterUrl');
});

it('rejects an id that is not a canonical uuid without touching the API', function (string $id): void {
    $this->actingAs(posterUser())->get(route('videocore.api.poster', $id))->assertNotFound();
    $this->fake->assertNothingCalled();
})->with([
    'plain text' => ['not-a-uuid'],
    'upper case' => ['0198C7A2-0000-7000-8000-000000000001'],
    'no dashes' => ['0198c7a2000070008000000000000001'],
    'path trick' => ['..%2F..%2Fetc'],
]);

it('returns 404 for a video that is not in the mirror, or belongs to another account', function (): void {
    $stranger = posterSeed($this, ['has_poster' => true], mirrorAccount: '0198c7a2-0000-7000-8000-0000000000aa');
    $unknown = $this->fake->seedVideo(['has_poster' => true])->id;

    $this->actingAs(posterUser())->get(route('videocore.api.poster', $stranger))->assertNotFound();
    $this->actingAs(posterUser())->get(route('videocore.api.poster', $unknown))->assertNotFound();
    $this->fake->assertNotCalled('posterUrl');
});

it('requires videocore_access', function (): void {
    $id = posterSeed($this, ['has_poster' => true]);

    $this->actingAs(posterUser(['post_access']))->get(route('videocore.api.poster', $id))->assertForbidden();
});

it('redirects a guest to the login page', function (): void {
    $this->get(route('videocore.api.poster', posterSeed($this, ['has_poster' => true])))->assertRedirect();
});

it('falls back to the placeholder once a session exceeds its poster budget', function (): void {
    config(['videocore.library.poster_per_minute' => 2]);
    $id = posterSeed($this, ['has_poster' => true]);
    $this->actingAs(posterUser());

    $statuses = array_map(fn (): int => $this->get(route('videocore.api.poster', $id))->getStatusCode(), [1, 2, 3]);

    expect($statuses)->toBe([302, 302, 200]);
    $this->fake->assertCalled('posterUrl', 2);
});
