<?php

declare(strict_types=1);

namespace Core45\VideoCore\Permissions;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * spatie/laravel-permission (v6 and v8). The permissions are created for `videocore.permissions.spatie.guard`
 * (default `web`) and granted to the roles named in `videocore.permissions.spatie.roles` (default
 * `super_admin`, `admin`; a role that does not exist is skipped). The permission cache is cleared after
 * every change. Uses the models configured in `permission.models`.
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
                $role = $this->roleClass()::query()->where('name', $roleName)->where('guard_name', $guard)->first();

                if ($role instanceof Role && ! $role->permissions()->whereKey($permission->getKey())->exists()) {
                    $role->givePermissionTo($permission);
                    $granted++;
                }
            }
        }

        $this->forgetCache();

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
        return 'roles '.implode(', ', self::roleNames()).' (guard '.self::guard().')';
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
