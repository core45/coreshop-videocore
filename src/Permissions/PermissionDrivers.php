<?php

declare(strict_types=1);

namespace Core45\VideoCore\Permissions;

use Core45\VideoCore\Support\InstalledPackages;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * Picks the permission driver from `videocore.permissions.driver`: `coreshop9`, `spatie`, `none`, or
 * `auto` (default): `spatie` when spatie/laravel-permission is installed, `coreshop9` when the CoreShop 9
 * tables exist, otherwise `none`.
 */
final readonly class PermissionDrivers
{
    public function __construct(private InstalledPackages $packages) {}

    public function resolve(): PermissionDriver
    {
        $configured = config('videocore.permissions.driver', 'auto');

        return match ($configured) {
            'coreshop9' => new CoreShop9Driver,
            'spatie' => $this->spatie(),
            'none' => new NullDriver,
            'auto', null => $this->detect(),
            default => throw new InvalidArgumentException('videocore.permissions.driver must be auto, coreshop9, spatie or none.'),
        };
    }

    /**
     * The built-in driver with this name, or null for an unknown name (or `spatie` without the package).
     */
    public function named(string $name): ?PermissionDriver
    {
        return match ($name) {
            'coreshop9' => new CoreShop9Driver,
            'spatie' => $this->packages->hasSpatiePermission() ? new SpatieDriver : null,
            'none' => new NullDriver,
            default => null,
        };
    }

    private function detect(): PermissionDriver
    {
        if ($this->packages->hasSpatiePermission()) {
            return new SpatieDriver;
        }

        try {
            $hasCoreShopTables = Schema::hasTable('permissions') && Schema::hasTable('permission_role') && Schema::hasTable('roles')
                && Schema::hasColumn('permissions', 'title');
        } catch (Throwable) {
            $hasCoreShopTables = false;
        }

        return $hasCoreShopTables ? new CoreShop9Driver : new NullDriver;
    }

    private function spatie(): PermissionDriver
    {
        if (! $this->packages->hasSpatiePermission()) {
            throw new InvalidArgumentException('videocore.permissions.driver is "spatie" but spatie/laravel-permission is not installed.');
        }

        return new SpatieDriver;
    }
}
