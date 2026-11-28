<?php

declare(strict_types=1);

use Core45\VideoCore\Api\VideoCoreAnalyticsClient;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\Post;
use Core45\VideoCore\Tests\Fixtures\Models\Product;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Tests\Fixtures\Models\Webinar;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPartElement;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Yajra\DataTables\DataTablesServiceProvider;

beforeEach(function (): void {
    app()->register(DataTablesServiceProvider::class);
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    Http::preventStrayRequests();
    DB::statement('PRAGMA defer_foreign_keys = ON');

    config([
        'videocore.url' => 'https://video.example.test',
        'videocore.api_key' => 'sk_super_secret_key_value',
        'videocore.embed_secret' => null,
        'videocore.origins' => ['https://shop.example.test'],
        'videocore.library.used_in_cache_seconds' => 60,
    ]);

    $this->api = new FakeVideoCoreApi;
    app()->instance(VideoCoreApi::class, $this->api);
    app()->instance(VideoCoreAnalyticsApi::class, new FakeVideoCoreAnalyticsApi);
});

it('binds the real analytics client by default, so a host binding or a fake replaces it', function (): void {
    app()->forgetInstance(VideoCoreAnalyticsApi::class);

    expect(resolve(VideoCoreAnalyticsApi::class))->toBeInstanceOf(VideoCoreAnalyticsClient::class);
});

it('has every named route the areas link to, with the same parameter name on both sides', function (): void {
    foreach ([
        'admin.videocore.connection', 'admin.videocore.library.index', 'admin.videocore.library.data',
        'admin.videocore.library.show', 'videocore.api.poster', 'admin.videocore.analytics.index',
        'admin.videocore.sync.run', 'videocore.api.uploads.ticket', 'videocore.api.uploads.completed',
    ] as $name) {
        expect(Route::has($name))->toBeTrue($name);
    }

    foreach (['admin.videocore.library.show', 'videocore.api.poster'] as $name) {
        expect(Route::getRoutes()->getByName($name)->parameterNames())->toBe(['video']);
    }
});

it('renders the library, detail and connection pages with every slot filled', function (): void {
    $video = $this->api->seedVideo(['title' => 'Lesson one', 'has_poster' => true]);
    $accountId = FakeVideoCoreApi::defaultAccountData()['account']['id'];
    VideoCoreVideo::factory()->forAccount($accountId)->create(['video_id' => $video->id, 'title' => 'Lesson one', 'has_poster' => true]);
    DB::table('post_translations')->insert([
        'post_id' => 1, 'locale' => 'pl', 'video' => 'https://video.example.test/embed/'.$video->id,
        'title' => 'Blog about breathing',
    ]);
    $user = VideoCoreFixtures::admin();

    $library = $this->actingAs($user)->get(route('admin.videocore.library.index'))->assertOk();
    $library->assertSee(__('videocore::sync.status.title'))
        ->assertSee(__('videocore::uploads.button'))
        ->assertSee(route('videocore.api.uploads.ticket', absolute: false), false);

    $row = $this->actingAs($user)->getJson(route('admin.videocore.library.data', ['draw' => 1, 'start' => 0, 'length' => 25]))->assertOk()->json('data.0');
    expect($row['title'])->toContain(route('admin.videocore.library.show', ['video' => $video->id]))
        ->and($row['poster'])->toContain(route('videocore.api.poster', ['video' => $video->id]))
        ->and($row['used_in'])->toContain('Blog about breathing');

    $detail = $this->actingAs($user)->get(route('admin.videocore.library.show', ['video' => $video->id]))->assertOk();
    $detail->assertSee('id="videocore-used-in"', false)
        ->assertSee('id="videocore-video-summary"', false)
        ->assertSee('Blog about breathing')
        ->assertSee(route('videocore.api.poster', ['video' => $video->id]), false);

    $this->actingAs($user)->get(route('admin.videocore.connection'))->assertOk();
});

it('renders the detail page with the real analytics client when the server refuses it', function (): void {
    app()->forgetInstance(VideoCoreAnalyticsApi::class);
    Http::fake(['*' => Http::response(['reason' => 'api_key_invalid', 'message' => 'Invalid.', 'action' => null], 401)]);

    $video = $this->api->seedVideo(['title' => 'Lesson one']);
    $user = VideoCoreFixtures::admin();

    $this->actingAs($user)->get(route('admin.videocore.library.show', ['video' => $video->id]))
        ->assertOk()
        ->assertSee('id="videocore-video-summary"', false);
});

it('forgets the cached used-in scan when content is saved or deleted', function (): void {
    $scanner = resolve(UsedInScanner::class);
    $videoId = '0198c7a2-0000-7000-8000-000000000001';

    expect($scanner->referencesFor($videoId))->toBe([]);

    DB::table('post_translations')->insert([
        'post_id' => 7, 'locale' => 'pl', 'video' => 'https://video.example.test/embed/'.$videoId,
        'title' => 'New post',
    ]);

    expect($scanner->referencesFor($videoId))->toBe([]);

    Event::dispatch('eloquent.saved: '.Post::class, [new Post]);

    expect($scanner->referencesFor($videoId))->toHaveCount(1);

    DB::table('post_translations')->where('post_id', 7)->delete();
    Event::dispatch('eloquent.deleted: '.Post::class, [new Post]);

    expect($scanner->referencesFor($videoId))->toBe([]);
});

it('listens to all five content models and ignores unrelated ones', function (): void {
    foreach ([Post::class, Product::class, Webinar::class, WebinarPart::class, WebinarPartElement::class] as $model) {
        expect(Event::hasListeners('eloquent.saved: '.$model))->toBeTrue($model)
            ->and(Event::hasListeners('eloquent.deleted: '.$model))->toBeTrue($model);
    }

    Cache::put('videocore.library.used_in', ['sentinel'], 60);
    Event::dispatch('eloquent.saved: '.User::class, [new User]);

    expect(Cache::get('videocore.library.used_in'))->toBe(['sentinel']);
});
