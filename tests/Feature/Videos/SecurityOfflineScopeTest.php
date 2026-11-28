<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Yajra\DataTables\DataTablesServiceProvider;

const OFFLINE_CURRENT = '0198c7a2-0000-7000-8000-0000000000aa';
const OFFLINE_FOREIGN = '0198c7a2-0000-7000-8000-0000000000bb';
const OFFLINE_FOREIGN_VIDEO = '0198c7a2-0000-7000-8000-000000000b01';
const OFFLINE_CURRENT_VIDEO = '0198c7a2-0000-7000-8000-000000000a01';

beforeEach(function (): void {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    // The library table needs the DataTables provider, which the test app does not auto-discover.
    app()->register(DataTablesServiceProvider::class);
    Cache::flush();
    config(['videocore.url' => 'https://video.example.test', 'videocore.api_key' => 'sk_test_key_value']);

    $this->fake = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->fake);
    app()->instance(VideoCoreAnalyticsApi::class, new FakeVideoCoreAnalyticsApi);

    VideoCoreVideo::factory()->forAccount(OFFLINE_FOREIGN)->create([
        'video_id' => OFFLINE_FOREIGN_VIDEO, 'title' => 'Foreign account title', 'state' => 'failed',
        'failure_reason' => 'foreign-failure-reason',
        'embed_rules' => [['id' => 'r1', 'origin' => 'https://foreign-rule.example', 'path_mode' => 'off', 'path_rule' => null]],
    ]);
    VideoCoreVideo::factory()->forAccount(OFFLINE_CURRENT)->create(['video_id' => OFFLINE_CURRENT_VIDEO, 'title' => 'Current account title']);
});

/**
 * Makes the API fail for the page load and for the account lookup that follows it.
 */
function offlineApiDown(mixed $test): void
{
    $test->fake->failNextAsUnavailable();
    $test->fake->failNextAsUnavailable();
}

it('never shows another account\'s saved row on the video page when the API is down and the account is unknown', function (): void {
    offlineApiDown($this);

    $response = $this->actingAs(VideoCoreFixtures::admin())
        ->get(route('admin.videocore.library.show', ['video' => OFFLINE_FOREIGN_VIDEO]));

    $response->assertRedirect()->assertSessionHas('videocore_error');
    expect($response->getContent())->not->toContain('Foreign account title');
});

it('never shows another account\'s saved row when the remembered account is a different one', function (): void {
    CurrentAccount::remember(OFFLINE_CURRENT);
    offlineApiDown($this);

    $response = $this->actingAs(VideoCoreFixtures::admin(false))
        ->get(route('admin.videocore.library.show', ['video' => OFFLINE_FOREIGN_VIDEO]));

    $response->assertRedirect();
    expect($response->getContent())->not->toContain('Foreign account title')->not->toContain('foreign-failure-reason')->not->toContain('foreign-rule.example');
});

it('still shows the saved row of the remembered account when the API is down', function (): void {
    CurrentAccount::remember(OFFLINE_CURRENT);
    offlineApiDown($this);

    $this->actingAs(VideoCoreFixtures::admin(false))
        ->get(route('admin.videocore.library.show', ['video' => OFFLINE_CURRENT_VIDEO]))
        ->assertOk()
        ->assertSee('Current account title');
});

it('does not leak the foreign row through library data or picker search while the API is down', function (): void {
    offlineApiDown($this);
    $user = VideoCoreFixtures::admin(false);

    $table = $this->actingAs($user)->getJson(route('admin.videocore.library.data', ['draw' => 1, 'start' => 0, 'length' => 25]))->assertOk()->getContent();
    $picker = $this->getJson(route('videocore.api.picker.search'))->assertOk()->getContent();

    expect($table.$picker)->not->toContain('Foreign account title')->not->toContain('foreign-failure-reason');
});
