<?php

declare(strict_types=1);

namespace Core45\VideoCore\Permissions;

use Illuminate\Support\Facades\DB;

/**
 * CoreShop 9 permission tables (`permissions` with `title` and soft deletes, `permission_role`, `roles`).
 * Both permissions are granted to every role that holds `videocore.permissions.coreshop9.reference`
 * (default `setting_access`), so whoever manages the shop settings gets the Videos menu.
 */
final class CoreShop9Driver implements PermissionDriver
{
    public const string DEFAULT_REFERENCE = 'setting_access';

    public function name(): string
    {
        return 'coreshop9';
    }

    public static function reference(): string
    {
        $reference = config('videocore.permissions.coreshop9.reference', self::DEFAULT_REFERENCE);

        return is_string($reference) && $reference !== '' ? $reference : self::DEFAULT_REFERENCE;
    }

    public function install(): array
    {
        $now = now();
        $created = [];
        $granted = 0;

        $roleIds = DB::table('permissions')
            ->join('permission_role', 'permission_role.permission_id', '=', 'permissions.id')
            ->where('permissions.title', self::reference())
            ->whereNull('permissions.deleted_at')
            ->pluck('permission_role.role_id');

        foreach (self::PERMISSIONS as $title) {
            $permissionId = DB::table('permissions')->where('title', $title)->whereNull('deleted_at')->value('id');

            if ($permissionId === null) {
                $permissionId = DB::table('permissions')->insertGetId(['title' => $title, 'created_at' => $now, 'updated_at' => $now]);
                $created[] = $title;
            }

            foreach ($roleIds as $roleId) {
                $alreadyGranted = DB::table('permission_role')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $alreadyGranted) {
                    DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
                    $granted++;
                }
            }
        }

        return ['created' => $created, 'granted' => $granted];
    }

    public function uninstall(): void
    {
        $ids = DB::table('permissions')->whereIn('title', self::PERMISSIONS)->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }

    public function problems(): array
    {
        $missing = [];
        $unheld = [];

        foreach (self::PERMISSIONS as $title) {
            $permissionId = DB::table('permissions')->where('title', $title)->whereNull('deleted_at')->value('id');

            if ($permissionId === null) {
                $missing[] = $title;
            } elseif (! DB::table('permission_role')->where('permission_id', $permissionId)->exists()) {
                $unheld[] = $title;
            }
        }

        return ['missing' => $missing, 'unheld' => $unheld];
    }

    public function grantees(): string
    {
        return 'roles holding '.self::reference();
    }
}
