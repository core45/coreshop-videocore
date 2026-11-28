<?php

declare(strict_types=1);

use Core45\VideoCore\Admin\AdminDriver;
use Core45\VideoCore\Contracts\ContentEditUrl;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Host\FilamentContentEditUrl;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Player\PlayerView;
use Core45\VideoCore\Testing\FakeVideoCoreApi;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Illuminate\Support\Facades\Route;

it('picks the filament driver in auto mode when a panel is registered', function (): void {
    expect(resolve(AdminDriver::class))->toBe(AdminDriver::Filament);
});

it('loads the shared endpoints but no Blade page', function (): void {
    expect(Route::has('admin.videocore.library.index'))->toBeFalse()
        ->and(Route::has('admin.videocore.library.show'))->toBeFalse()
        ->and(Route::has('admin.videocore.connection'))->toBeFalse()
        ->and(Route::has('videocore.api.picker.search'))->toBeTrue()
        ->and(Route::has('videocore.api.uploads.ticket'))->toBeTrue()
        ->and(Route::has('videocore.api.uploads.completed'))->toBeTrue()
        ->and(Route::has('videocore.api.poster'))->toBeTrue()
        ->and(Route::getRoutes()->getByName('videocore.api.picker.search')?->uri())->toBe('admin/videocore-api/picker/search');
});

it('registers the sign route with the configured prefix, name and middleware', function (): void {
    $sign = Route::getRoutes()->getByName('dashboard.videocore.sign');

    expect(Route::has('customer.videocore.sign'))->toBeFalse()
        ->and($sign?->uri())->toBe('dashboard/videocore/sign')
        ->and($sign?->gatherMiddleware())->toBe(['web', 'auth', 'verified'])
        ->and(PlayerView::signUrl())->toBe('/dashboard/videocore/sign');
});

it('binds the Filament edit links, which yield no link while the shop has no such resource', function (): void {
    $editUrls = resolve(ContentEditUrl::class);

    expect($editUrls)->toBeInstanceOf(FilamentContentEditUrl::class)
        ->and($editUrls->for(ContentType::Webinar, 1))->toBeNull();
});

it('answers the upload completion without a Blade redirect', function (): void {
    VideoCoreFixtures::configure();
    $api = new FakeVideoCoreApi;
    $video = $api->seedVideo();
    $this->app->instance(VideoCoreApi::class, $api);

    $this->actingAs(VideoCoreFixtures::admin())
        ->postJson('admin/videocore-api/uploads/completed', ['video_id' => $video->id])
        ->assertOk()
        ->assertJson(['video_id' => $video->id, 'redirect' => null]);
});
