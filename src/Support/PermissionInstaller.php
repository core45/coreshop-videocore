<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Core45\VideoCore\Permissions\CoreShop9Driver;
use Core45\VideoCore\Permissions\PermissionDriver;
use Core45\VideoCore\Permissions\PermissionDrivers;

/**
 * The admin permissions of the VideoCore integration (`videocore_access`, `videocore_manage`), installed
 * through the bound {@see PermissionDriver} (by default the driver of `videocore.permissions.driver`,
 * {@see PermissionDrivers}; a shop may bind its own). Used by the package
 * migration and `php artisan videocore:permissions`; idempotent.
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
        return $this->driver()->install();
    }

    public function uninstall(): void
    {
        $this->driver()->uninstall();
    }

    /**
     * @return array{missing: list<string>, unheld: list<string>}
     */
    public function problems(): array
    {
        return $this->driver()->problems();
    }
}
