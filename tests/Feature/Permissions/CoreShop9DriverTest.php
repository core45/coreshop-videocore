<?php

declare(strict_types=1);

use Core45\VideoCore\Permissions\CoreShop9Driver;
use Core45\VideoCore\Permissions\PermissionDrivers;
use Core45\VideoCore\Support\InstalledPackages;
use Core45\VideoCore\Support\PermissionInstaller;
use Core45\VideoCore\Tests\Fixtures\FakeInstalledPackages;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function coreShop9Tables(): void
{
    Schema::create('permissions', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('roles', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->timestamps();
    });
    Schema::create('permission_role', function (Blueprint $table): void {
        $table->unsignedBigInteger('role_id');
        $table->unsignedBigInteger('permission_id');
    });
}

/**
 * @return int the role id
 */
function roleHolding(string $title, string $permission): int
{
    $permissionId = DB::table('permissions')->where('title', $permission)->value('id') ?? DB::table('permissions')->insertGetId(['title' => $permission]);
    $roleId = DB::table('roles')->insertGetId(['title' => $title]);
    DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);

    return $roleId;
}

/**
 * @return list<string>
 */
function grantedTitles(int $roleId): array
{
    return DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
        ->where('role_id', $roleId)->orderBy('title')->pluck('title')->all();
}

beforeEach(function (): void {
    coreShop9Tables();
    config(['videocore.permissions.driver' => 'coreshop9']);
});

it('creates both permissions and grants them to the roles holding the reference permission, once', function (): void {
    $admin = roleHolding('Admin', 'setting_access');
    $staff = roleHolding('Staff', 'order_access');

    $first = (new PermissionInstaller)->install();
    $second = (new PermissionInstaller)->install();

    expect($first)->toBe(['created' => ['videocore_access', 'videocore_manage'], 'granted' => 2])
        ->and($second)->toBe(['created' => [], 'granted' => 0])
        ->and(DB::table('permissions')->where('title', 'videocore_access')->count())->toBe(1)
        ->and(grantedTitles($admin))->toBe(['setting_access', 'videocore_access', 'videocore_manage'])
        ->and(grantedTitles($staff))->toBe(['order_access'])
        ->and((new PermissionInstaller)->problems())->toBe(['missing' => [], 'unheld' => []]);
});

it('uses the configured reference permission', function (): void {
    config(['videocore.permissions.coreshop9.reference' => 'video_admin']);
    $editor = roleHolding('Editor', 'video_admin');
    $admin = roleHolding('Admin', 'setting_access');

    (new PermissionInstaller)->install();

    expect(grantedTitles($editor))->toBe(['video_admin', 'videocore_access', 'videocore_manage'])
        ->and(grantedTitles($admin))->toBe(['setting_access']);
});

it('runs through the package migration and rolls back only its own two permissions', function (): void {
    $admin = roleHolding('Admin', 'setting_access');
    $migration = require __DIR__.'/../../../database/migrations/2026_11_22_100000_add_videocore_permissions.php';

    $migration->up();
    $migration->up();

    expect(grantedTitles($admin))->toBe(['setting_access', 'videocore_access', 'videocore_manage']);

    $migration->down();

    expect(DB::table('permissions')->pluck('title')->all())->toBe(['setting_access'])
        ->and(grantedTitles($admin))->toBe(['setting_access']);
});

it('reports missing and unheld permissions', function (): void {
    expect((new PermissionInstaller)->problems())->toBe(['missing' => ['videocore_access', 'videocore_manage'], 'unheld' => []]);

    (new PermissionInstaller)->install();

    expect((new PermissionInstaller)->problems())->toBe(['missing' => [], 'unheld' => ['videocore_access', 'videocore_manage']]);
});

it('detects the CoreShop 9 tables in auto mode when spatie is absent', function (): void {
    config(['videocore.permissions.driver' => 'auto']);
    $this->app->instance(InstalledPackages::class, new FakeInstalledPackages($this->app));

    expect(resolve(PermissionDrivers::class)->resolve())->toBeInstanceOf(CoreShop9Driver::class);
});

it('runs the videocore:permissions command through the driver', function (): void {
    roleHolding('Admin', 'setting_access');

    $this->artisan('videocore:permissions')
        ->expectsOutputToContain('videocore_access')
        ->assertExitCode(0);

    expect(DB::table('permissions')->where('title', 'videocore_manage')->exists())->toBeTrue();
});
