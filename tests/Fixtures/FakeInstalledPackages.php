<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures;

use Core45\VideoCore\Support\InstalledPackages;
use Illuminate\Contracts\Foundation\Application;

/**
 * Simulates which optional packages a shop has, whatever is installed in vendor.
 */
final class FakeInstalledPackages extends InstalledPackages
{
    public function __construct(
        Application $app,
        private readonly bool $filamentPanel = false,
        private readonly bool $dataTables = false,
        private readonly bool $spatie = false,
        private readonly bool $localization = false,
        private readonly bool $shield = false,
    ) {
        parent::__construct($app);
    }

    public function has(string $class): bool
    {
        return match ($class) {
            self::FILAMENT => $this->filamentPanel,
            self::DATATABLES => $this->dataTables,
            self::SPATIE_PERMISSION => $this->spatie,
            self::LOCALIZATION => $this->localization,
            default => parent::has($class),
        };
    }

    public function hasFilamentPanel(): bool
    {
        return $this->filamentPanel;
    }

    public function hasFilamentShield(): bool
    {
        return $this->shield;
    }

    public function hasSpatiePermission(): bool
    {
        return $this->spatie;
    }

    public function hasDataTables(): bool
    {
        return $this->dataTables;
    }

    public function hasLocalization(): bool
    {
        return $this->localization;
    }
}
