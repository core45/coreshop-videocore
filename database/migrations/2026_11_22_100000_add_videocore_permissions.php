<?php

declare(strict_types=1);

use Core45\VideoCore\Support\PermissionInstaller;
use Illuminate\Database\Migrations\Migration;

/**
 * Permissions of the VideoCore integration, installed by the driver of `videocore.permissions.driver`
 * (CoreShop 9 tables, spatie/laravel-permission or none; {@see PermissionInstaller}).
 * `php artisan videocore:permissions` runs the same step again. `down` removes only the package's two
 * permissions and their grants.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new PermissionInstaller)->install();
    }

    public function down(): void
    {
        (new PermissionInstaller)->uninstall();
    }
};
