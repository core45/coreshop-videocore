<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Illuminate\Support\Facades\DB;

/**
 * The admin permissions of the VideoCore integration (`videocore_access`, `videocore_manage`). Creates a
 * missing one and grants both to every role that holds `setting_access`. Idempotent: it never duplicates a
 * permission or a grant and never removes anything, so it is safe after a host seeder rebuilt the
 * permission tables (`php artisan videocore:permissions`). Used by the package migration too.
 */
final class PermissionInstaller
{
    public const string REFERENCE_PERMISSION = 'setting_access';

    /** @var list<string> */
    public const array PERMISSIONS = ['videocore_access', 'videocore_manage'];

    /**
     * @return array{created: list<string>, granted: int} the permissions created and the role grants added
     */
    public function install(): array
    {
        $now = now();
        $created = [];
        $granted = 0;

        $roleIds = DB::table('permissions')
            ->join('permission_role', 'permission_role.permission_id', '=', 'permissions.id')
            ->where('permissions.title', self::REFERENCE_PERMISSION)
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

    /**
     * @return array{missing: list<string>, unheld: list<string>} permissions that do not exist, and existing
     *                                                            ones that no role holds
     */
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
}
