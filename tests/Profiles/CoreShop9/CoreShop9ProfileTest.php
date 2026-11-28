<?php

declare(strict_types=1);

use Core45\VideoCore\Doctor\Checks\CoreShop9ProfileCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Permissions\CoreShop9Driver;
use Core45\VideoCore\Permissions\PermissionDrivers;
use Core45\VideoCore\Support\RouteGroups;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

it('wraps the routes in the localized group with web first and the staff middleware last', function (): void {
    $locale = RouteGroups::LOCALE_MIDDLEWARE;

    expect(RouteGroups::isLocalized())->toBeTrue()
        ->and(Route::getRoutes()->getByName('admin.videocore.library.index')?->gatherMiddleware())->toBe(['web', ...$locale, 'auth', 'verified', 'staffmember'])
        ->and(Route::getRoutes()->getByName('videocore.api.picker.search')?->gatherMiddleware())->toBe(['web', ...$locale, 'auth', 'verified', 'staffmember'])
        ->and(Route::getRoutes()->getByName('customer.videocore.sign')?->gatherMiddleware())->toBe(['web', ...$locale, 'auth']);
});

it('uses the CoreShop 9 permission driver', function (): void {
    expect(resolve(PermissionDrivers::class)->resolve())->toBeInstanceOf(CoreShop9Driver::class)
        ->and(CoreShop9Driver::reference())->toBe('setting_access');
});

it('passes the CoreShop 9 profile doctor check', function (): void {
    expect(resolve(CoreShop9ProfileCheck::class)->run(resolve(DoctorContext::class))->status)->toBe(CheckStatus::Ok);
});

it('answers 404 to a customer without the customer panel ability', function (): void {
    // The locale middleware aliases belong to the host; the gate is what this test is about.
    $this->withoutMiddleware(RouteGroups::LOCALE_MIDDLEWARE);
    config(['videocore.url' => Shop::VIDEOCORE_URL, 'videocore.embed_secret' => 'vcsk_profile_secret_0123456789abcdef', 'videocore.origins' => ['https://shop.example']]);
    $user = Shop::customer();
    $webinar = Shop::webinar(Shop::videoUrl());
    Shop::enrol($user, $webinar);
    $payload = ['type' => 'webinar', 'id' => $webinar->id, 'locale' => 'pl'];

    Gate::define('customer_panel_access', fn (): bool => false);

    $this->actingAs($user)->withHeader('Origin', 'https://shop.example')
        ->postJson('https://shop.example/customer/videocore/sign', $payload)
        ->assertNotFound();

    Gate::define('customer_panel_access', fn (): bool => true);

    $this->postJson('https://shop.example/customer/videocore/sign', $payload)->assertOk();
});

it('scans the promo setting named in extra_sources', function (): void {
    config(['videocore.url' => Shop::VIDEOCORE_URL, 'videocore.library.used_in_cache_seconds' => 0, 'coreshop.promo_free_lesson_video_url' => Shop::videoUrl()]);

    $references = resolve(UsedInScanner::class)->referencesFor(Shop::VIDEO_ID);

    expect($references)->toHaveCount(1)
        ->and($references[0]->type->value)->toBe('promo')
        ->and($references[0]->isPublicContext())->toBeTrue()
        ->and($references[0]->title)->toBe(__('videocore::library.used_in.types.promo'));
});
