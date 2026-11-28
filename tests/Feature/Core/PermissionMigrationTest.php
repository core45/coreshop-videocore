<?php

declare(strict_types=1);

use Core45\VideoCore\VideoCoreServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    // The CoreShop 9 permission tables; the package migration works on them through the coreshop9 driver.
    config(['videocore.permissions.driver' => 'coreshop9']);

    Schema::create('roles', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->timestamps();
    });
    Schema::create('permissions', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('permission_role', function (Blueprint $table): void {
        $table->unsignedBigInteger('role_id');
        $table->unsignedBigInteger('permission_id');
    });
});

function videoCoreMigration(): object
{
    return require VideoCoreServiceProvider::migrationsPath().'/2026_11_22_100000_add_videocore_permissions.php';
}

function seedSettingHolders(): void
{
    $now = now();
    DB::table('roles')->insert([
        ['id' => 1, 'title' => 'Admin', 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'title' => 'Staff', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $settingId = DB::table('permissions')->insertGetId(['title' => 'setting_access', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('permission_role')->insert(['role_id' => 1, 'permission_id' => $settingId]);
}

/**
 * @return list<string>
 */
function videoCoreGrants(): array
{
    return DB::table('permission_role')
        ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
        ->whereIn('permissions.title', ['videocore_access', 'videocore_manage'])
        ->orderBy('permissions.title')->orderBy('permission_role.role_id')
        ->get(['permissions.title', 'permission_role.role_id'])
        ->map(fn ($row): string => $row->title.':'.$row->role_id)
        ->all();
}

it('grants both permissions to the roles holding setting_access, idempotently', function (): void {
    seedSettingHolders();

    videoCoreMigration()->up();
    videoCoreMigration()->up();

    expect(videoCoreGrants())->toBe(['videocore_access:1', 'videocore_manage:1'])
        ->and(DB::table('permissions')->whereIn('title', ['videocore_access', 'videocore_manage'])->count())->toBe(2);
});

it('creates the permissions without grants when no role holds setting_access', function (): void {
    videoCoreMigration()->up();

    expect(DB::table('permissions')->where('title', 'videocore_access')->exists())->toBeTrue()
        ->and(videoCoreGrants())->toBe([]);
});

it('removes the permissions and their grants on down', function (): void {
    seedSettingHolders();
    videoCoreMigration()->up();

    videoCoreMigration()->down();

    expect(videoCoreGrants())->toBe([])
        ->and(DB::table('permissions')->whereIn('title', ['videocore_access', 'videocore_manage'])->count())->toBe(0)
        ->and(DB::table('permissions')->where('title', 'setting_access')->exists())->toBeTrue();
});

it('leaves the permission tables alone with the none driver', function (): void {
    config(['videocore.permissions.driver' => 'none']);
    seedSettingHolders();

    videoCoreMigration()->up();

    expect(DB::table('permissions')->whereIn('title', ['videocore_access', 'videocore_manage'])->count())->toBe(0);
});
