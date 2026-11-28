<?php

declare(strict_types=1);

use Core45\VideoCore\Doctor\Checks\SpatieTeamsCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Support\PermissionInstaller;
use Core45\VideoCore\Tests\Profiles\SpatieTeamsProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

// Bound here rather than in tests/Pest.php: no directory binding there covers tests/Profiles/Teams.
uses(SpatieTeamsProfile::class, RefreshDatabase::class);

beforeEach(function (): void {
    config(['videocore.permissions.spatie.roles' => ['super_admin', 'admin']]);
    (new PermissionInstaller)->uninstall();
});

function teamRole(string $name, ?int $teamId): Role
{
    // forceFill and save: Role::create() refuses a team role whose name a global role already has, and the
    // guarded-column check caches the columns of a roles table without a team column from earlier profiles.
    $role = new Role;
    $role->forceFill(['name' => $name, 'guard_name' => 'web', 'team_id' => $teamId])->save();

    return $role;
}

it('grants only the global roles when teams are on, never a same-named team role', function (): void {
    $global = teamRole('admin', null);
    $teamAdmin = teamRole('admin', 7);
    $teamOnly = teamRole('super_admin', 7);
    Log::spy();

    $result = (new PermissionInstaller)->install();

    expect($result['granted'])->toBe(2)
        ->and($global->permissions()->pluck('name')->sort()->values()->all())->toBe(['videocore_access', 'videocore_manage'])
        ->and($teamAdmin->permissions()->count())->toBe(0)
        ->and($teamOnly->permissions()->count())->toBe(0);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'super_admin'))->once();

    $doctor = resolve(SpatieTeamsCheck::class)->run(resolve(DoctorContext::class));

    expect($doctor->status)->toBe(CheckStatus::Warn)
        ->and($doctor->detail)->toContain('exist only inside teams')
        ->toEndWith('super_admin; grant them per team yourself, or list global roles');
});

it('passes the doctor when every configured role exists globally', function (): void {
    teamRole('admin', null);
    teamRole('super_admin', null);
    teamRole('admin', 3);

    (new PermissionInstaller)->install();

    expect(resolve(SpatieTeamsCheck::class)->run(resolve(DoctorContext::class))->status)->toBe(CheckStatus::Ok);
});
