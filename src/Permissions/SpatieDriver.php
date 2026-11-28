<?php

declare(strict_types=1);

namespace Core45\VideoCore\Permissions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * spatie/laravel-permission (v6 and v8). The permissions are created for `videocore.permissions.spatie.guard`
 * (default `web`) and granted to the roles named in `videocore.permissions.spatie.roles` (a role that does
 * not exist is skipped; an empty list grants nothing, and the shop assigns both permissions itself, for
 * example through Filament Shield). The permission cache is cleared after every change. Uses the models
 * configured in `permission.models`.
 *
 * Teams (`permission.teams` true): only global roles (team column null) are granted. A role name is not
 * unique across teams, so granting by name would hand the admin permissions to a same-named role of every
 * team; a configured role that exists only inside teams is skipped, logged, and reported by videocore:doctor.
 *
 * Filament Shield: list both names in `filament-shield.custom_permissions` (videocore:doctor checks it), or a
 * role save in Shield's editor drops them.
 */
final class SpatieDriver implements PermissionDriver
{
    public function name(): string
    {
        return 'spatie';
    }

    public function install(): array
    {
        $created = [];
        $granted = 0;
        $guard = self::guard();

        foreach (self::PERMISSIONS as $name) {
            $permission = $this->findPermission($name);

            if ($permission === null) {
                $permission = $this->permissionClass()::query()->create(['name' => $name, 'guard_name' => $guard]);
                $created[] = $name;
            }

            foreach (self::roleNames() as $roleName) {
                $query = $this->roleClass()::query()->where('name', $roleName)->where('guard_name', $guard);

                if (self::usesTeams()) {
                    $query->whereNull(self::teamColumn());
                }

                $role = $query->first();

                if ($role instanceof Role && ! $role->permissions()->whereKey($permission->getKey())->exists()) {
                    $role->givePermissionTo($permission);
                    $granted++;
                }
            }
        }

        $this->forgetCache();

        $teamOnly = $this->teamOnlyRoleNames();

        if ($teamOnly !== []) {
            Log::warning('VideoCore: spatie teams are on, so the admin permissions were granted only to global roles; these configured roles exist only inside teams and got nothing: '.implode(', ', $teamOnly).'.');
        }

        return ['created' => $created, 'granted' => $granted];
    }

    public function uninstall(): void
    {
        foreach (self::PERMISSIONS as $name) {
            $permission = $this->findPermission($name);

            if ($permission === null) {
                continue;
            }

            $permission->roles()->detach();
            $permission->users()->detach();
            $permission->delete();
        }

        $this->forgetCache();
    }

    public function problems(): array
    {
        $missing = [];
        $unheld = [];

        foreach (self::PERMISSIONS as $name) {
            $permission = $this->findPermission($name);

            if ($permission === null) {
                $missing[] = $name;
            } elseif (! $permission->roles()->exists()) {
                $unheld[] = $name;
            }
        }

        return ['missing' => $missing, 'unheld' => $unheld];
    }

    public function grantees(): string
    {
        $roles = self::roleNames();

        if ($roles === []) {
            return 'no role (videocore.permissions.spatie.roles is empty: list the roles there, or assign both permissions through Filament Shield)';
        }

        return (self::usesTeams() ? 'global roles ' : 'roles ').implode(', ', $roles).' (guard '.self::guard().')';
    }

    /**
     * With teams on: the configured role names that exist for the guard only inside a team (team column not
     * null) and so are never granted. Empty without teams.
     *
     * @return list<string>
     */
    public function teamOnlyRoleNames(): array
    {
        if (! self::usesTeams()) {
            return [];
        }

        $names = [];

        foreach (self::roleNames() as $roleName) {
            $roles = $this->roleClass()::query()->where('name', $roleName)->where('guard_name', self::guard());

            if ((clone $roles)->exists() && ! $roles->whereNull(self::teamColumn())->exists()) {
                $names[] = $roleName;
            }
        }

        return $names;
    }

    /**
     * Read from spatie's own registrar, so the value is exactly the one spatie itself uses.
     */
    public static function usesTeams(): bool
    {
        return resolve(PermissionRegistrar::class)->teams;
    }

    private static function teamColumn(): string
    {
        $column = resolve(PermissionRegistrar::class)->teamsKey;

        return $column !== '' ? $column : 'team_id';
    }

    private function findPermission(string $name): ?Permission
    {
        $permission = $this->permissionClass()::query()->where('name', $name)->where('guard_name', self::guard())->first();

        return $permission instanceof Permission ? $permission : null;
    }

    /**
     * @return class-string<Permission>
     */
    private function permissionClass(): string
    {
        return self::modelClass('permission', Permission::class);
    }

    /**
     * @return class-string<Role>
     */
    private function roleClass(): string
    {
        return self::modelClass('role', Role::class);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $default
     * @return class-string<T>
     */
    private static function modelClass(string $key, string $default): string
    {
        $class = config('permission.models.'.$key, $default);

        if (! is_string($class) || ! is_a($class, $default, true)) {
            throw new InvalidArgumentException("permission.models.{$key} must be a subclass of {$default}.");
        }

        return $class;
    }

    private function forgetCache(): void
    {
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private static function guard(): string
    {
        $guard = config('videocore.permissions.spatie.guard', 'web');

        return is_string($guard) && $guard !== '' ? $guard : 'web';
    }

    /**
     * @return list<string>
     */
    private static function roleNames(): array
    {
        return array_values(array_filter((array) config('videocore.permissions.spatie.roles', []), static fn (mixed $role): bool => is_string($role) && $role !== ''));
    }
}
