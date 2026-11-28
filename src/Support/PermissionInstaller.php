<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Core45\VideoCore\Permissions\CoreShop9Driver;
use Core45\VideoCore\Permissions\PermissionDriver;
use Core45\VideoCore\Permissions\PermissionDrivers;
use Core45\VideoCore\Permissions\PermissionInstallRecord;
use Illuminate\Support\Facades\Log;

/**
 * The admin permissions of the VideoCore integration (`videocore_access`, `videocore_manage`), installed
 * through the bound {@see PermissionDriver} (by default the driver of `videocore.permissions.driver`,
 * {@see PermissionDrivers}; a shop may bind its own). Used by the package migration and
 * `php artisan videocore:permissions`; idempotent. Every install records the driver it used
 * ({@see PermissionInstallRecord}), and uninstall uses the recorded driver, so a rollback after a config
 * change still removes what was installed, through the driver that installed it.
 */
final class PermissionInstaller
{
    /** The CoreShop 9 driver's default reference permission. */
    public const string REFERENCE_PERMISSION = CoreShop9Driver::DEFAULT_REFERENCE;

    /** @var list<string> */
    public const array PERMISSIONS = PermissionDriver::PERMISSIONS;

    public function driver(): PermissionDriver
    {
        return resolve(PermissionDriver::class);
    }

    /**
     * @return array{created: list<string>, granted: int}
     */
    public function install(): array
    {
        $driver = $this->driver();
        $result = $driver->install();

        PermissionInstallRecord::rememberDriver($driver->name());

        return $result;
    }

    /**
     * Removes the permissions through the driver that installed them. Without a record (an install older
     * than the record) the bound driver is used. An unknown recorded driver removes nothing and logs it.
     */
    public function uninstall(): void
    {
        $recorded = PermissionInstallRecord::driver();
        $driver = $recorded === null ? $this->driver() : $this->driverNamed($recorded);

        if (! $driver instanceof PermissionDriver) {
            Log::warning('VideoCore: the permissions were installed by the driver "'.$recorded.'", which is not available now, so they were left in place.');

            return;
        }

        $driver->uninstall();
        PermissionInstallRecord::forget();
    }

    /**
     * @return array{missing: list<string>, unheld: list<string>}
     */
    public function problems(): array
    {
        return $this->driver()->problems();
    }

    private function driverNamed(string $name): ?PermissionDriver
    {
        $bound = $this->driver();

        return $bound->name() === $name ? $bound : resolve(PermissionDrivers::class)->named($name);
    }
}
