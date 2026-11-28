<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Video;
use Core45\VideoCore\Enums\PathMode;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Videos\UsedInReference;
use Core45\VideoCore\Videos\UsedInReferences;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

/**
 * A stand-in for the library area's scanner: a fixed list of references.
 */
final class VideoPageStubReferences extends UsedInReferences
{
    /**
     * @param  list<UsedInReference>  $items
     */
    public function __construct(private readonly array $items) {}

    public function for(string $videoId): array
    {
        return $this->items;
    }
}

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
    // The analytics summary included by the page must never reach a real server.
    app()->instance(VideoCoreAnalyticsApi::class, new FakeVideoCoreAnalyticsApi);
    $this->accountId = FakeVideoCoreApi::defaultAccountData()['account']['id'];
});

/**
 * @param  list<string>  $permissions
 */
function videoPageUser(array $permissions = ['videocore_access', 'videocore_manage']): User
{
    foreach (['videocore_access', 'videocore_manage'] as $ability) {
        $allowed = in_array($ability, $permissions, true);
        Gate::define($ability, static fn (?User $user = null): bool => $allowed);
    }

    return User::query()->create(['name' => 'Staff', 'email' => 'staff-'.uniqid().'@example.test']);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function videoPageSeed(FakeVideoCoreApi $fake, array $attributes = []): Video
{
    return $fake->seedVideo($attributes + ['title' => 'Lesson one']);
}

function videoPageShow(string $videoId): string
{
    return route('admin.videocore.library.show', ['video' => $videoId]);
}

function videoPageLibraryUrl(): string
{
    return Route::has('admin.videocore.library.index') ? route('admin.videocore.library.index') : route('admin.videocore.connection');
}

// ---- Page render ------------------------------------------------------------------------------

it('shows a live video, refreshes the mirror and offers the forms', function (): void {
    $video = videoPageSeed($this->fake, ['description' => 'About breathing']);

    $this->actingAs(videoPageUser())
        ->get(videoPageShow($video->id))
        ->assertOk()
        ->assertSee('Lesson one')
        ->assertSee('About breathing')
        ->assertSee(__('videocore::videos.details.save'))
        ->assertSee(__('videocore::videos.player.save'))
        ->assertSee(__('videocore::videos.embed.heading'))
        ->assertDontSee(__('videocore::videos.offline_notice', ['reason' => '']));

    $this->fake->assertCalled('getVideo', 1);
    expect(VideoMirror::forAccount($this->accountId)->find($video->id)?->title)->toBe('Lesson one');
});

it('renders every video state', function (string $state): void {
    $video = videoPageSeed($this->fake, ['state' => $state]);

    $this->actingAs(videoPageUser())
        ->get(videoPageShow($video->id))
        ->assertOk()
        ->assertSee(__('videocore::common.video_states.'.$state));
})->with(['uploading', 'validating', 'queued', 'processing', 'ready', 'failed', 'archived']);

it('shows the failure reason and the reprocess button only for a failed video', function (): void {
    $failed = videoPageSeed($this->fake, ['state' => 'failed', 'failure_reason' => 'The source could not be decoded.']);
    $ready = videoPageSeed($this->fake);
    $reprocess = route('admin.videocore.videos.reprocess', ['video' => $failed->id]);

    $this->actingAs(videoPageUser())->get(videoPageShow($failed->id))
        ->assertSee('The source could not be decoded.')
        ->assertSee($reprocess);
    $this->actingAs(videoPageUser())->get(videoPageShow($ready->id))
        ->assertDontSee(route('admin.videocore.videos.reprocess', ['video' => $ready->id]));
});

it('shows a deleted video read-only without forms or embed code', function (): void {
    $video = videoPageSeed($this->fake, ['state' => 'deleted']);

    $this->actingAs(videoPageUser())
        ->get(videoPageShow($video->id))
        ->assertOk()
        ->assertSee(__('videocore::videos.deleted_notice'))
        ->assertDontSee(__('videocore::videos.details.save'))
        ->assertDontSee(__('videocore::videos.danger.delete_confirm_title'));

    $this->fake->assertNotCalled('embedCode');
});

it('falls back to the saved mirror row with a notice when the API is unreachable', function (): void {
    $video = videoPageSeed($this->fake);
    VideoCoreVideo::factory()->forAccount($this->accountId)->create(['video_id' => $video->id, 'title' => 'Saved title']);
    $this->fake->failNextAsUnavailable();

    $this->actingAs(videoPageUser())
        ->get(videoPageShow($video->id))
        ->assertOk()
        ->assertSee('Saved title')
        ->assertSee(__('videocore::videos.errors.unavailable'))
        ->assertSee(__('videocore::videos.offline_readonly'))
        ->assertDontSee(__('videocore::videos.details.save'))
        ->assertSee(__('videocore::videos.header.updated'))
        ->assertDontSee(__('videocore::videos.header.created'));
});

it('shows the created date of a live video', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->get(videoPageShow($video->id))
        ->assertOk()
        ->assertSee(__('videocore::videos.header.created'));
});

it('redirects with an error when the API is unreachable and nothing is saved', function (): void {
    $video = videoPageSeed($this->fake);
    $this->fake->failNextAsUnavailable();

    $this->actingAs(videoPageUser())
        ->get(videoPageShow($video->id))
        ->assertRedirect(videoPageLibraryUrl())
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.unavailable'));
});

it('answers the host 404 for an unknown or malformed id and drops a stale mirror row', function (): void {
    VideoCoreVideo::factory()->forAccount($this->accountId)->create(['video_id' => '0198c7a2-0000-7000-8000-00000000dead']);

    $this->actingAs(videoPageUser())->get(videoPageShow('0198c7a2-0000-7000-8000-00000000dead'))->assertNotFound();
    $this->actingAs(videoPageUser())->get('/admin/videocore/videos/not-a-uuid')->assertNotFound();

    expect(VideoMirror::forAccount($this->accountId)->find('0198c7a2-0000-7000-8000-00000000dead'))->toBeNull();
});

it('shows the shop-origin warning only when none of the shop origins is allowed', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())->get(videoPageShow($video->id))
        ->assertSee(__('videocore::videos.rules.shop_not_allowed'));

    $this->fake->seedRule($video->id, 'https://shop.example.test');

    $this->actingAs(videoPageUser())->get(videoPageShow($video->id))
        ->assertDontSee(__('videocore::videos.rules.shop_not_allowed'));
});

it('never renders the API key, the signing secret or a poster URL', function (): void {
    config(['videocore.embed_secret' => 'vcsk_super_secret_signing_value']);
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->get(videoPageShow($video->id))
        ->assertOk()
        ->assertDontSee('sk_super_secret_key_value')
        ->assertDontSee('vcsk_super_secret_signing_value')
        ->assertDontSee('vc_sig')
        ->assertDontSee('X-Amz');

    $this->fake->assertNotCalled('posterUrl');
});

// ---- Permissions ------------------------------------------------------------------------------

it('guards every route with the right permission', function (): void {
    $video = videoPageSeed($this->fake);
    $id = $video->id;
    $rule = '0198c7a2-0000-7000-8000-0000000000a1';
    $manageRoutes = [
        ['patch', route('admin.videocore.videos.details', ['video' => $id])],
        ['patch', route('admin.videocore.videos.player', ['video' => $id])],
        ['post', route('admin.videocore.videos.rules.store', ['video' => $id])],
        ['post', route('admin.videocore.videos.rules.shop-origins', ['video' => $id])],
        ['delete', route('admin.videocore.videos.rules.destroy', ['video' => $id, 'rule' => $rule])],
        ['patch', route('admin.videocore.videos.protection', ['video' => $id])],
        ['post', route('admin.videocore.videos.reprocess', ['video' => $id])],
        ['post', route('admin.videocore.videos.archive', ['video' => $id])],
        ['delete', route('admin.videocore.videos.destroy', ['video' => $id])],
    ];

    $viewer = videoPageUser(['videocore_access']);

    foreach ($manageRoutes as [$method, $url]) {
        $this->actingAs($viewer)->{$method}($url)->assertForbidden();
    }

    $this->actingAs($viewer)->get(videoPageShow($id))->assertOk();
    $this->actingAs($viewer)->get(route('admin.videocore.videos.status', ['video' => $id]))->assertOk();

    $this->fake->assertNotCalled('updateVideo');
    $this->fake->assertNotCalled('deleteVideo');
});

it('refuses a staff user without videocore_access on the page and the status route', function (): void {
    $video = videoPageSeed($this->fake);
    $outsider = videoPageUser(['post_access']);

    $this->actingAs($outsider)->get(videoPageShow($video->id))->assertForbidden();
    $this->actingAs($outsider)->get(route('admin.videocore.videos.status', ['video' => $video->id]))->assertForbidden();
    $this->fake->assertNotCalled('getVideo');
});

it('does not offer forms or the danger zone to a viewer without videocore_manage', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser(['videocore_access']))
        ->get(videoPageShow($video->id))
        ->assertOk()
        ->assertSee(__('videocore::videos.no_access_to_change'))
        ->assertDontSee(__('videocore::videos.danger.heading'));
});

it('redirects a guest to the login page', function (): void {
    Route::get('/login', static fn (): string => 'login')->name('login');
    app('router')->getRoutes()->refreshNameLookups();
    $video = videoPageSeed($this->fake);

    $this->get(videoPageShow($video->id))->assertRedirect();
});

// ---- Details and player ---------------------------------------------------------------------

it('saves the details sending only title and description, and refreshes the mirror', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.details', ['video' => $video->id]), ['title' => '  New title ', 'description' => ''])
        ->assertRedirect()
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.details'));

    expect($this->fake->calls('updateVideo')[0]['arguments']['fields'])->toBe(['title' => 'New title', 'description' => null])
        ->and(VideoMirror::forAccount($this->accountId)->find($video->id)?->title)->toBe('New title');
});

it('validates the details against the contract limits', function (array $input, string $field): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.details', ['video' => $video->id]), $input)
        ->assertSessionHasErrors([$field], null, 'details');

    $this->fake->assertNotCalled('updateVideo');
})->with([
    'missing title' => [['title' => '', 'description' => 'x'], 'title'],
    'title too long' => [['title' => str_repeat('a', 256)], 'title'],
    'description too long' => [['title' => 'ok', 'description' => str_repeat('a', 5001)], 'description'],
]);

it('maps the API field errors onto the details form', function (): void {
    $video = videoPageSeed($this->fake);
    $this->fake->failNextWithReason('validation_failed', errors: ['title' => ['The title is not allowed.']]);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.details', ['video' => $video->id]), ['title' => 'Nope'])
        ->assertSessionHasErrors(['title' => 'The title is not allowed.'], null, 'details');
});

it('saves the player options sending only the embed fields', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.player', ['video' => $video->id]), ['sizing' => 'fixed', 'width' => '800', 'height' => '450', 'autoplay' => '1', 'loop' => '1'])
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.player'));

    expect($this->fake->calls('updateVideo')[0]['arguments']['fields'])->toBe(['embed' => [
        'sizing' => 'fixed', 'width' => 800, 'height' => 450, 'autoplay' => true, 'mute' => false, 'loop' => true,
    ]])->and($this->fake->video($video->id)->embed->width)->toBe(800);
});

it('validates the player bounds and maps API field errors', function (): void {
    $video = videoPageSeed($this->fake);
    $url = route('admin.videocore.videos.player', ['video' => $video->id]);

    $this->actingAs(videoPageUser())->patch($url, ['sizing' => 'fixed', 'width' => '100', 'height' => '5000'])
        ->assertSessionHasErrors(['width', 'height'], null, 'player');
    $this->actingAs(videoPageUser())->patch($url, ['sizing' => 'stretch', 'width' => '640', 'height' => '360'])
        ->assertSessionHasErrors(['sizing'], null, 'player');

    $this->fake->failNextWithReason('validation_failed', errors: ['embed.width' => ['Width is off.']]);
    $this->actingAs(videoPageUser())->patch($url, ['sizing' => 'fixed', 'width' => '640', 'height' => '360'])
        ->assertSessionHasErrors(['width' => 'Width is off.'], null, 'player');
});

it('translates an already_deleted refusal on a write', function (): void {
    $video = videoPageSeed($this->fake);
    $this->fake->failNextWithReason('already_deleted');

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.details', ['video' => $video->id]), ['title' => 'Late'])
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.already_deleted'));
});

it('shows a generic message with the reason code for an unknown refusal', function (): void {
    $video = videoPageSeed($this->fake);
    $this->fake->failNextWithReason('brand_new_reason', status: 409);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.details', ['video' => $video->id]), ['title' => 'Late'])
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.generic', ['reason' => 'brand_new_reason', 'status' => 409]));
});

// ---- Allowed websites -------------------------------------------------------------------------

it('adds a rule and refreshes the mirror rules', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.rules.store', ['video' => $video->id]), ['origin' => 'https://Shop.Example.test/', 'path_mode' => 'off'])
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.rule', ['origin' => 'https://shop.example.test']));

    expect(VideoMirror::forAccount($this->accountId)->find($video->id)?->embed_rules)->toHaveCount(1);
});

it('replaces a rule whose path settings differ, as the contract says', function (): void {
    $video = videoPageSeed($this->fake);
    $this->fake->seedRule($video->id, 'https://shop.example.test');

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.rules.store', ['video' => $video->id]), ['origin' => 'https://shop.example.test', 'path_mode' => 'prefix', 'path_rule' => '/lessons'])
        ->assertSessionHas('videocore_status');

    $rules = $this->fake->video($video->id)->embedRules;
    expect($rules)->toHaveCount(1)
        ->and($rules[0]->pathMode)->toBe(PathMode::Prefix)
        ->and($rules[0]->pathRule)->toBe('/lessons');
    $this->fake->assertCalled('removeEmbedRule', 1);
});

it('validates a rule locally and maps the API invalid_origin refusal', function (): void {
    $video = videoPageSeed($this->fake);
    $url = route('admin.videocore.videos.rules.store', ['video' => $video->id]);

    $this->actingAs(videoPageUser())->post($url, ['origin' => 'http://shop.example.test', 'path_mode' => 'off'])
        ->assertSessionHasErrors(['origin'], null, 'rules');
    $this->actingAs(videoPageUser())->post($url, ['origin' => 'https://shop.example.test', 'path_mode' => 'exact', 'path_rule' => 'no-slash'])
        ->assertSessionHasErrors(['path_rule'], null, 'rules');
    $this->fake->assertNotCalled('addEmbedRule');

    $this->fake->failNextWithReason('invalid_origin');
    $this->actingAs(videoPageUser())->post($url, ['origin' => 'https://bad_host.test', 'path_mode' => 'off'])
        ->assertSessionHasErrors(['origin' => __('videocore::videos.errors.invalid_origin')], null, 'rules');
});

it('removes a rule and treats an already removed rule as success', function (): void {
    $video = videoPageSeed($this->fake);
    $rule = $this->fake->seedRule($video->id, 'https://shop.example.test');

    $this->actingAs(videoPageUser())
        ->delete(route('admin.videocore.videos.rules.destroy', ['video' => $video->id, 'rule' => $rule->id]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.rule_removed'));
    expect($this->fake->video($video->id)->embedRules)->toBe([]);

    $this->actingAs(videoPageUser())
        ->delete(route('admin.videocore.videos.rules.destroy', ['video' => $video->id, 'rule' => $rule->id]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.rule_removed'));
});

it('asks for confirmation before removing a rule', function (): void {
    $video = videoPageSeed($this->fake);
    $this->fake->seedRule($video->id, 'https://shop.example.test');

    $this->actingAs(videoPageUser())->get(videoPageShow($video->id))
        ->assertSee('return confirm(', false);
});

it('adds the missing shop origins and leaves existing rules untouched', function (): void {
    config(['videocore.origins' => ['https://shop.example.test', 'https://www.shop.example.test']]);
    $video = videoPageSeed($this->fake);
    $this->fake->seedRule($video->id, 'https://shop.example.test', PathMode::Prefix, '/lessons');

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.rules.shop-origins', ['video' => $video->id]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.shop_origins', ['count' => 1]));

    $origins = collect($this->fake->video($video->id)->embedRules)->keyBy('origin');
    expect($origins)->toHaveCount(2)
        ->and($origins['https://shop.example.test']->pathRule)->toBe('/lessons')
        ->and($origins['https://www.shop.example.test']->pathMode)->toBe(PathMode::Off);

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.rules.shop-origins', ['video' => $video->id]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.shop_origins_already'));
});

it('refuses "add this shop\'s websites" when no shop origin is configured', function (): void {
    config(['videocore.origins' => []]);
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.rules.shop-origins', ['video' => $video->id]))
        ->assertSessionHas('videocore_error', __('videocore::videos.rules.no_shop_origins'));
    $this->fake->assertNotCalled('addEmbedRule');
});

// ---- Protection -------------------------------------------------------------------------------

it('hides the protection section without an embed secret and shows it with one', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())->get(videoPageShow($video->id))
        ->assertDontSee(__('videocore::videos.protection.heading'));

    config(['videocore.embed_secret' => 'vcsk_configured']);

    $this->actingAs(videoPageUser())->get(videoPageShow($video->id))
        ->assertSee(__('videocore::videos.protection.heading'))
        ->assertSee(__('videocore::videos.protection.explain'));
});

it('switches protection on sending only that field', function (): void {
    config(['videocore.embed_secret' => 'vcsk_configured']);
    $this->fake->withSigningSecret();
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.protection', ['video' => $video->id]), ['require_signed_embed' => '1'])
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.protection_on'));

    expect($this->fake->calls('updateVideo')[0]['arguments']['fields'])->toBe(['embed' => ['require_signed_embed' => true]])
        ->and(VideoMirror::forAccount($this->accountId)->find($video->id)?->require_signed_embed)->toBeTrue();
});

it('refuses to switch protection on while the video is used on public content, naming it', function (): void {
    config(['videocore.embed_secret' => 'vcsk_configured']);
    app()->instance(UsedInReferences::class, new VideoPageStubReferences([
        new UsedInReference('Product: Breath course', null, true),
        new UsedInReference('Webinar: Lesson 1', null, false),
    ]));
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.protection', ['video' => $video->id]), ['require_signed_embed' => '1'])
        ->assertSessionHas('videocore_error', __('videocore::videos.protection.refused_public', ['content' => 'Product: Breath course']));

    $this->fake->assertNotCalled('updateVideo');
});

it('shows the signing_secret_missing refusal as a message about the VideoCore panel', function (): void {
    config(['videocore.embed_secret' => 'vcsk_configured']);
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.protection', ['video' => $video->id]), ['require_signed_embed' => '1'])
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.signing_secret_missing'));
});

it('lets protection be switched off even when public content uses the video', function (): void {
    config(['videocore.embed_secret' => 'vcsk_configured']);
    app()->instance(UsedInReferences::class, new VideoPageStubReferences([new UsedInReference('Post', null, true)]));
    $video = videoPageSeed($this->fake, ['embed' => ['require_signed_embed' => true]]);

    $this->actingAs(videoPageUser())
        ->patch(route('admin.videocore.videos.protection', ['video' => $video->id]), ['require_signed_embed' => '0'])
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.protection_off'));
});

// ---- Danger zone ------------------------------------------------------------------------------

it('reprocesses a failed video and refreshes the mirror', function (): void {
    $video = videoPageSeed($this->fake, ['state' => 'failed', 'failure_reason' => 'Broken']);

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.reprocess', ['video' => $video->id]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.reprocess'));

    expect(VideoMirror::forAccount($this->accountId)->find($video->id)?->state_code)->toBe('queued');
});

it('shows the reprocess refusals no_source and video_not_failed', function (string $reason): void {
    $video = videoPageSeed($this->fake, ['state' => 'failed']);
    $this->fake->failNextWithReason($reason);

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.reprocess', ['video' => $video->id]))
        ->assertSessionHas('videocore_error', __('videocore::videos.errors.'.$reason));
})->with(['no_source', 'video_not_failed']);

it('archives after a confirmation that says archived videos cannot play again', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())->get(videoPageShow($video->id))
        ->assertSee(__('videocore::videos.danger.archive_confirm'))
        ->assertSee(__('videocore::videos.danger.archive_help'));

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.archive', ['video' => $video->id]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.archive'));
    expect(VideoMirror::forAccount($this->accountId)->find($video->id)?->state_code)->toBe('archived');

    $this->actingAs(videoPageUser())
        ->post(route('admin.videocore.videos.archive', ['video' => $video->id]))
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.archive'));
});

it('deletes, redirects to the library and counts an already deleted video as success', function (): void {
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->delete(route('admin.videocore.videos.destroy', ['video' => $video->id]))
        ->assertRedirect(videoPageLibraryUrl())
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.delete'));
    expect(VideoMirror::forAccount($this->accountId)->find($video->id)?->isTombstone())->toBeTrue();

    $this->actingAs(videoPageUser())
        ->delete(route('admin.videocore.videos.destroy', ['video' => $video->id]))
        ->assertRedirect(videoPageLibraryUrl())
        ->assertSessionHas('videocore_status', __('videocore::videos.saved.delete'));
});

it('names the content still using the video in the delete confirmation', function (): void {
    app()->instance(UsedInReferences::class, new VideoPageStubReferences([new UsedInReference('Webinar: Lesson 1', null, false)]));
    $video = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())->get(videoPageShow($video->id))
        ->assertSee(__('videocore::videos.danger.delete_confirm'))
        ->assertSee(__('videocore::videos.danger.delete_used_in', ['content' => 'Webinar: Lesson 1']));
});

// ---- Polling route ----------------------------------------------------------------------------

it('answers the status route with the header and a terminal flag', function (): void {
    $processing = videoPageSeed($this->fake, ['state' => 'processing']);
    $ready = videoPageSeed($this->fake);

    $this->actingAs(videoPageUser())
        ->getJson(route('admin.videocore.videos.status', ['video' => $processing->id]))
        ->assertOk()
        ->assertJson(['state' => 'processing', 'terminal' => false])
        ->assertJsonPath('html', fn (string $html): bool => str_contains($html, __('videocore::common.video_states.processing')));

    $this->actingAs(videoPageUser())
        ->getJson(route('admin.videocore.videos.status', ['video' => $ready->id]))
        ->assertJson(['state' => 'ready', 'terminal' => true]);

    $this->actingAs(videoPageUser())
        ->getJson(route('admin.videocore.videos.status', ['video' => '0198c7a2-0000-7000-8000-00000000dead']))
        ->assertNotFound();
});

it('starts the header polling only for a video that is still being processed', function (): void {
    // The fixture layout only stacks "scripts"; the package page fills the yielded "scripts" section like a host layout does.
    View::addLocation(__DIR__.'/views');
    config(['videocore.admin.blade.layout' => 'polling-layout']);
    $processing = videoPageSeed($this->fake, ['state' => 'queued']);
    $ready = videoPageSeed($this->fake);

    $escaped = static fn (string $videoId): string => str_replace('/', '\/', route('admin.videocore.videos.status', ['video' => $videoId]));

    $this->actingAs(videoPageUser())->get(videoPageShow($processing->id))
        ->assertSee($escaped($processing->id), false);
    $this->actingAs(videoPageUser())->get(videoPageShow($ready->id))
        ->assertDontSee($escaped($ready->id), false);
});

// ---- Translations -----------------------------------------------------------------------------

it('has the same translation keys in en and pl and every literal key used exists', function (): void {
    $root = dirname(__DIR__, 3);
    $english = require $root.'/resources/lang/en/videos.php';
    $polish = require $root.'/resources/lang/pl/videos.php';
    $flatten = static function (array $tree, string $prefix = '') use (&$flatten): array {
        $keys = [];
        foreach ($tree as $key => $value) {
            is_array($value) ? $keys = [...$keys, ...$flatten($value, $prefix.$key.'.')] : $keys[] = $prefix.$key;
        }

        return $keys;
    };

    expect($flatten($polish))->toEqualCanonicalizing($flatten($english));

    $used = [];
    foreach (['resources/views/admin/videos', 'src/Http/Controllers/Admin', 'src/Videos'] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            preg_match_all("/videocore::videos\.([a-z_.]+)'/", (string) file_get_contents($file->getPathname()), $matches);
            $used = [...$used, ...$matches[1]];
        }
    }

    $literal = array_filter(array_unique($used), static fn (string $key): bool => ! str_ends_with($key, '.'));

    expect(array_values(array_diff($literal, $flatten($english))))->toBe([]);
});
