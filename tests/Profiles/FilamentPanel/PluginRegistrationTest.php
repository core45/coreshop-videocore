<?php

declare(strict_types=1);

use Core45\VideoCore\Admin\AdminDriver;
use Core45\VideoCore\Filament\Pages\AnalyticsPage;
use Core45\VideoCore\Filament\Pages\ConnectionPage;
use Core45\VideoCore\Filament\Pages\UploadPage;
use Core45\VideoCore\Filament\Pages\VideoPage;
use Core45\VideoCore\Filament\Pages\VideosPage;
use Core45\VideoCore\Filament\VideoCorePlugin;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;

it('resolves the filament admin driver from the real panel', function (): void {
    expect(resolve(AdminDriver::class))->toBe(AdminDriver::Filament);
});

it('registers the five pages on the panel that adds the plugin', function (): void {
    $panel = Filament::getPanel('admin');

    expect($panel->hasPlugin(VideoCorePlugin::ID))->toBeTrue()
        ->and($panel->getPages())->toContain(VideosPage::class, VideoPage::class, UploadPage::class, AnalyticsPage::class, ConnectionPage::class);
});

it('registers the Filament pages and the shared endpoints but no Blade admin route', function (): void {
    expect(Route::has('admin.videocore.library.index'))->toBeFalse()
        ->and(Route::has('admin.videocore.library.show'))->toBeFalse()
        ->and(Route::has('admin.videocore.connection'))->toBeFalse()
        ->and(Route::has('videocore.api.poster'))->toBeTrue()
        ->and(Route::has('filament.admin.pages.videocore'))->toBeTrue();
});

it('routes the video page by a canonical id only', function (): void {
    $route = Route::getRoutes()->getByName('filament.admin.pages.videocore.videos.show');

    expect($route?->uri())->toBe('admin/videocore/videos/{video}')
        ->and(VideoPage::getUrl(['video' => VideoCoreFixtures::VIDEO_ID], isAbsolute: false))->toBe('/admin/videocore/videos/'.VideoCoreFixtures::VIDEO_ID)
        ->and($route?->wheres['video'] ?? null)->not->toBeNull();
});

it('uses the configured navigation group and keeps the video page out of the navigation', function (): void {
    expect(VideosPage::getNavigationGroup())->toBe('Media')
        ->and(UploadPage::getNavigationGroup())->toBe('Media')
        ->and(VideoPage::shouldRegisterNavigation())->toBeFalse();
});

it('accepts Filament 5 and refuses another major version with a clear message', function (): void {
    VideoCorePlugin::ensureSupportedFilament('5.12.0.0');
    VideoCorePlugin::ensureSupportedFilament(null);
    VideoCorePlugin::ensureSupportedFilament('dev-main');

    expect(VideoCorePlugin::installedFilamentVersion())->toStartWith('5.')
        ->and(fn () => VideoCorePlugin::ensureSupportedFilament('4.3.1.0'))->toThrow(RuntimeException::class, 'filament/filament 5.x only')
        ->and(fn () => VideoCorePlugin::ensureSupportedFilament('v6.0.0'))->toThrow(RuntimeException::class);
});
