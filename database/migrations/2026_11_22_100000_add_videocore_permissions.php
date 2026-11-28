<?php

declare(strict_types=1);

use Core45\VideoCore\Support\PermissionInstaller;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permissions of the VideoCore integration, granted to every role that holds setting_access
 * ({@see PermissionInstaller}; `php artisan videocore:permissions` runs the same step again).
 * `down` names the two titles this migration created as literals, so a title added to
 * {@see PermissionInstaller::PERMISSIONS} later is never removed by rolling back this migration.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array TITLES = ['videocore_access', 'videocore_manage'];

    public function up(): void
    {
        (new PermissionInstaller)->install();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('title', self::TITLES)->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
