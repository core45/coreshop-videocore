<?php

declare(strict_types=1);

use Core45\VideoCore\Permissions\PermissionDrivers;
use Core45\VideoCore\Permissions\SpatieDriver;
use Core45\VideoCore\Support\PermissionInstaller;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    // Explicit, so these tests do not depend on the shipped default of the roles list.
    config(['videocore.permissions.spatie.roles' => ['super_admin', 'admin']]);

    // The package migration already installed both permissions (no role existed yet); start from none.
    (new PermissionInstaller)->uninstall();

    foreach (['super_admin', 'admin', 'editor'] as $name) {
        Role::query()->create(['name' => $name, 'guard_name' => 'web']);
    }
});

it('creates both permissions for the web guard and grants them to the configured roles, once', function (): void {
    $first = (new PermissionInstaller)->install();
    $second = (new PermissionInstaller)->install();

    expect(resolve(PermissionDrivers::class)->resolve())->toBeInstanceOf(SpatieDriver::class)
        ->and($first)->toBe(['created' => ['videocore_access', 'videocore_manage'], 'granted' => 4])
        ->and($second)->toBe(['created' => [], 'granted' => 0])
        ->and(Permission::query()->where('guard_name', 'web')->whereIn('name', ['videocore_access', 'videocore_manage'])->count())->toBe(2)
        ->and(Role::findByName('super_admin', 'web')->hasPermissionTo('videocore_manage'))->toBeTrue()
        ->and(Role::findByName('admin', 'web')->hasPermissionTo('videocore_access'))->toBeTrue()
        ->and(Role::findByName('editor', 'web')->permissions()->count())->toBe(0)
        ->and((new PermissionInstaller)->problems())->toBe(['missing' => [], 'unheld' => []]);
});

it('clears the permission cache after installing', function (): void {
    $registrar = resolve(PermissionRegistrar::class);
    expect($registrar->getPermissions()->pluck('name')->all())->not->toContain('videocore_access');

    (new PermissionInstaller)->install();

    expect($registrar->getPermissions()->pluck('name')->all())->toContain('videocore_access', 'videocore_manage');
});

it('grants the roles named in the config only', function (): void {
    config(['videocore.permissions.spatie.roles' => ['editor', 'missing_role']]);

    (new PermissionInstaller)->install();

    expect(Role::findByName('editor', 'web')->hasPermissionTo('videocore_access'))->toBeTrue()
        ->and(Role::findByName('admin', 'web')->permissions()->count())->toBe(0);
});

it('rolls back only its own two permissions', function (): void {
    $other = Permission::query()->create(['name' => 'order_access', 'guard_name' => 'web']);
    Role::findByName('admin', 'web')->givePermissionTo($other);
    $migration = require __DIR__.'/../../../database/migrations/2026_11_22_100000_add_videocore_permissions.php';

    $migration->up();
    $migration->down();

    expect(Permission::query()->pluck('name')->all())->toBe(['order_access'])
        ->and(Role::findByName('admin', 'web')->fresh()?->permissions->pluck('name')->all())->toBe(['order_access'])
        ->and(Role::query()->count())->toBe(3);
});

it('grants nothing with an empty roles list and says how to grant instead', function (): void {
    config(['videocore.permissions.spatie.roles' => []]);

    $result = (new PermissionInstaller)->install();

    expect($result)->toBe(['created' => ['videocore_access', 'videocore_manage'], 'granted' => 0])
        ->and(Role::query()->get()->every(fn (Role $role): bool => $role->permissions()->count() === 0))->toBeTrue()
        ->and(resolve(PermissionDrivers::class)->resolve()->grantees())->toContain('videocore.permissions.spatie.roles is empty')
        ->toContain('Filament Shield');
});

it('reports permissions that exist but no role holds', function (): void {
    config(['videocore.permissions.spatie.roles' => []]);

    (new PermissionInstaller)->install();

    expect((new PermissionInstaller)->problems())->toBe(['missing' => [], 'unheld' => ['videocore_access', 'videocore_manage']]);
});
