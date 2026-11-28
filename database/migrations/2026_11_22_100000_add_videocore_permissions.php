<?php

declare(strict_types=1);

use Core45\VideoCore\Permissions\PermissionInstallRecord;
use Core45\VideoCore\Support\PermissionInstaller;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permissions of the VideoCore integration, installed by the driver of `videocore.permissions.driver`
 * (CoreShop 9 tables, spatie/laravel-permission or none; {@see PermissionInstaller}).
 * `php artisan videocore:permissions` runs the same step again.
 *
 * Also creates the small key/value table `videocore_install_state` ({@see PermissionInstallRecord}) that
 * records which driver installed the permissions and which rows it created. It lives here because this is
 * the first package migration, and `down` must still read the record before the table goes. `down`
 * removes only the package's two permissions and their grants, through the recorded driver, then drops the
 * table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable(PermissionInstallRecord::TABLE)) {
            Schema::create(PermissionInstallRecord::TABLE, function (Blueprint $table): void {
                $table->string('key', 100)->primary();
                $table->text('value');
                $table->timestamps();
            });
        }

        (new PermissionInstaller)->install();
    }

    public function down(): void
    {
        (new PermissionInstaller)->uninstall();

        Schema::dropIfExists(PermissionInstallRecord::TABLE);
    }
};
