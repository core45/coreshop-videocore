<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Profiles;

use Core45\VideoCore\Support\InstalledPackages;
use Core45\VideoCore\Tests\Fixtures\FakeInstalledPackages;
use Core45\VideoCore\Tests\TestCase;

/**
 * A shop with a Filament panel and the `auto` admin driver (Filament simulated, not installed).
 */
abstract class FilamentProfile extends TestCase
{
    protected function defineProfile($app): void
    {
        $app['config']->set('videocore.admin.driver', 'auto');
        $app->singleton(InstalledPackages::class, static fn ($app): InstalledPackages => new FakeInstalledPackages($app, filamentPanel: true, dataTables: true));
    }
}
