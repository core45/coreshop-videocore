<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Illuminate\Contracts\Foundation\Application;
use Throwable;

/**
 * The one place that asks which optional packages the host has installed (Filament, Filament Shield,
 * spatie/laravel-permission, yajra DataTables, mcamara/laravel-localization). Everything else asks this
 * class, so a test can rebind it to simulate a package that is installed in vendor but absent in a shop.
 */
class InstalledPackages
{
    public const string FILAMENT = 'Filament\\Facades\\Filament';

    public const string SPATIE_PERMISSION = 'Spatie\\Permission\\Models\\Permission';

    public const string DATATABLES = 'Yajra\\DataTables\\Facades\\DataTables';

    public const string LOCALIZATION = 'Mcamara\\LaravelLocalization\\Facades\\LaravelLocalization';

    public function __construct(private readonly Application $app) {}

    public function has(string $class): bool
    {
        return class_exists($class) || interface_exists($class);
    }

    /**
     * Filament is installed and the host registered at least one panel. Panels are registered by the host's
     * panel providers in register(), so this is reliable from any boot() on.
     */
    public function hasFilamentPanel(): bool
    {
        if (! $this->has(self::FILAMENT) || ! $this->app->bound('filament')) {
            return false;
        }

        try {
            $manager = $this->app->make('filament');
        } catch (Throwable) {
            return false;
        }

        if (! is_object($manager) || ! method_exists($manager, 'getPanels')) {
            return false;
        }

        $panels = $manager->getPanels();

        return is_array($panels) && $panels !== [];
    }

    /**
     * Filament Shield publishes its configuration as `filament-shield`.
     */
    public function hasFilamentShield(): bool
    {
        return is_array(config('filament-shield'));
    }

    public function hasSpatiePermission(): bool
    {
        return $this->has(self::SPATIE_PERMISSION);
    }

    public function hasDataTables(): bool
    {
        return $this->has(self::DATATABLES);
    }

    public function hasLocalization(): bool
    {
        return $this->has(self::LOCALIZATION) && $this->app->bound('laravellocalization');
    }
}
