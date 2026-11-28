<?php

declare(strict_types=1);

use Core45\VideoCore\Admin\AdminDriver;
use Core45\VideoCore\Contracts\ContentEditUrl;
use Core45\VideoCore\Host\BladeContentEditUrl;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Player\PlayerView;
use Core45\VideoCore\Support\InstalledPackages;
use Core45\VideoCore\Tests\Fixtures\FakeInstalledPackages;
use Core45\VideoCore\VideoCoreServiceProvider;
use Illuminate\Support\Facades\Route;

it('loads the Blade pages, the shared endpoints and the sign route for the blade driver', function (): void {
    expect(resolve(AdminDriver::class))->toBe(AdminDriver::Blade)
        ->and(Route::has('admin.videocore.library.index'))->toBeTrue()
        ->and(Route::has('admin.videocore.library.show'))->toBeTrue()
        ->and(Route::has('admin.videocore.connection'))->toBeTrue()
        ->and(Route::has('videocore.api.picker.search'))->toBeTrue()
        ->and(Route::has('videocore.api.uploads.ticket'))->toBeTrue()
        ->and(Route::has('videocore.api.uploads.completed'))->toBeTrue()
        ->and(Route::has('videocore.api.poster'))->toBeTrue()
        ->and(Route::has('customer.videocore.sign'))->toBeTrue()
        ->and(Route::has('admin.videocore.picker.search'))->toBeFalse();
});

it('uses the configured prefixes and middleware', function (): void {
    $library = Route::getRoutes()->getByName('admin.videocore.library.index');
    $poster = Route::getRoutes()->getByName('videocore.api.poster');
    $sign = Route::getRoutes()->getByName('customer.videocore.sign');

    expect($library?->uri())->toBe('admin/videocore/library')
        ->and($library?->gatherMiddleware())->toBe(['web', 'auth'])
        ->and($poster?->uri())->toBe('admin/videocore/library/videos/{video}/poster')
        ->and($poster?->gatherMiddleware())->toBe(['web', 'auth'])
        ->and($sign?->uri())->toBe('customer/videocore/sign')
        ->and($sign?->gatherMiddleware())->toBe(['web', 'auth'])
        ->and(PlayerView::signUrl())->toBe('/customer/videocore/sign');
});

it('binds the Blade edit links', function (): void {
    Route::get('shop-admin/webinars/{webinar}/edit', fn () => 'edit')->name('admin.webinars.edit');
    Route::getRoutes()->refreshNameLookups();

    $editUrls = resolve(ContentEditUrl::class);

    expect($editUrls)->toBeInstanceOf(BladeContentEditUrl::class)
        ->and($editUrls->for(ContentType::Webinar, 7))->toEndWith('/shop-admin/webinars/7/edit')
        ->and($editUrls->for(ContentType::Post, 7))->toBeNull();
});

it('stops the boot with a clear message when the blade driver is chosen without yajra', function (): void {
    $this->app->instance(InstalledPackages::class, new FakeInstalledPackages($this->app));
    config(['videocore.admin.driver' => 'blade']);

    (new VideoCoreServiceProvider($this->app))->boot();
})->throws(RuntimeException::class, 'yajra/laravel-datatables-oracle');

it('refuses an unknown admin driver', function (): void {
    config(['videocore.admin.driver' => 'nova']);

    AdminDriver::resolve(resolve(InstalledPackages::class));
})->throws(InvalidArgumentException::class);
