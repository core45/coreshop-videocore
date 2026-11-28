<?php

declare(strict_types=1);

use Core45\VideoCore\Doctor\Checks\PermissionsCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Permissions\NullDriver;
use Core45\VideoCore\Permissions\PermissionDrivers;
use Core45\VideoCore\Permissions\SpatieDriver;
use Core45\VideoCore\Support\PermissionInstaller;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Illuminate\Support\Facades\Gate;

it('installs nothing and denies the abilities until the shop defines them', function (): void {
    $driver = resolve(PermissionDrivers::class)->resolve();
    $user = Shop::customer();

    expect($driver)->toBeInstanceOf(NullDriver::class)
        ->and($driver->install())->toBe(['created' => [], 'granted' => 0])
        ->and($driver->problems()['missing'])->toBe(['videocore_access', 'videocore_manage'])
        ->and(Gate::forUser($user)->allows('videocore_access'))->toBeFalse()
        ->and(resolve(PermissionsCheck::class)->run(resolve(DoctorContext::class))->status)->toBe(CheckStatus::Fail);

    Gate::define('videocore_access', fn (): bool => true);
    Gate::define('videocore_manage', fn (): bool => true);

    expect((new PermissionInstaller)->problems())->toBe(['missing' => [], 'unheld' => []])
        ->and(resolve(PermissionsCheck::class)->run(resolve(DoctorContext::class))->status)->toBe(CheckStatus::Ok);
});

it('picks the spatie driver in auto mode when spatie/laravel-permission is installed', function (): void {
    config(['videocore.permissions.driver' => 'auto']);

    expect(resolve(PermissionDrivers::class)->resolve())->toBeInstanceOf(SpatieDriver::class);
});

it('refuses an unknown driver name', function (): void {
    config(['videocore.permissions.driver' => 'bouncer']);

    resolve(PermissionDrivers::class)->resolve();
})->throws(InvalidArgumentException::class);
