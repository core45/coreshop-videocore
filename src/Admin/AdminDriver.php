<?php

declare(strict_types=1);

namespace Core45\VideoCore\Admin;

use Core45\VideoCore\Support\InstalledPackages;
use InvalidArgumentException;

/**
 * Which admin the package serves (`videocore.admin.driver`), resolved once in the service provider's boot():
 *
 * - `blade`: the package's own Blade pages (routes/admin.php) and the shared endpoints;
 * - `filament`: the shared endpoints only; the Filament plugin, registered in the host panel, adds the pages;
 * - `none`: no admin routes at all;
 * - `auto` (default): `filament` when Filament is installed and a panel is registered, otherwise `blade`.
 *   The Blade pages need yajra/laravel-datatables-oracle: when `auto` would pick `blade` without it, it
 *   resolves to `none` instead (the shop still boots, and videocore:doctor says why). An explicit `blade`
 *   without yajra stops the boot with a clear message.
 */
enum AdminDriver: string
{
    case Blade = 'blade';
    case Filament = 'filament';
    case None = 'none';

    public static function resolve(InstalledPackages $packages): self
    {
        $configured = config('videocore.admin.driver', 'auto');

        return match ($configured) {
            'blade' => self::Blade,
            'filament' => self::Filament,
            'none' => self::None,
            'auto', null => match (true) {
                $packages->hasFilamentPanel() => self::Filament,
                $packages->hasDataTables() => self::Blade,
                default => self::None,
            },
            default => throw new InvalidArgumentException('videocore.admin.driver must be auto, blade, filament or none.'),
        };
    }

    /**
     * Whether `auto` was configured and fell back to `none` because the Blade pages could not run.
     */
    public static function autoFellBack(InstalledPackages $packages, self $resolved): bool
    {
        $configured = config('videocore.admin.driver', 'auto');

        return ($configured === 'auto' || $configured === null) && $resolved === self::None && ! $packages->hasDataTables();
    }

    public function loadsBladePages(): bool
    {
        return $this === self::Blade;
    }

    public function loadsEndpoints(): bool
    {
        return $this !== self::None;
    }
}
