<?php

declare(strict_types=1);

use Core45\VideoCore\Admin\AdminDriver;
use Core45\VideoCore\Doctor\Checks\AdminDriverCheck;
use Core45\VideoCore\Doctor\Checks\ShieldPermissionsCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Permissions\NullDriver;
use Core45\VideoCore\Permissions\PermissionDrivers;
use Core45\VideoCore\Support\RouteGroups;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

it('boots without Filament, yajra, spatie and laravel-localization', function (): void {
    expect(array_keys(Artisan::all()))->toContain('videocore:doctor', 'videocore:permissions')
        ->and(resolve(AdminDriver::class))->toBe(AdminDriver::None)
        ->and(resolve(PermissionDrivers::class)->resolve())->toBeInstanceOf(NullDriver::class)
        ->and(RouteGroups::isLocalized())->toBeFalse()
        ->and(Route::has('admin.videocore.library.index'))->toBeFalse()
        ->and(Route::has('videocore.api.picker.search'))->toBeFalse()
        ->and(Route::has('customer.videocore.sign'))->toBeTrue();
});

it('explains in the doctor why no admin pages are served', function (): void {
    $result = resolve(AdminDriverCheck::class)->run(resolve(DoctorContext::class));

    expect($result->status)->toBe(CheckStatus::Warn)
        ->and($result->detail)->toContain('yajra/laravel-datatables-oracle');
});

it('skips the Shield check without Filament Shield', function (): void {
    expect(resolve(ShieldPermissionsCheck::class)->run(resolve(DoctorContext::class))->status)->toBe(CheckStatus::Skip);
});
