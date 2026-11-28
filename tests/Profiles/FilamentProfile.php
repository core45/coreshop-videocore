<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Profiles;

use Core45\VideoCore\Support\InstalledPackages;
use Core45\VideoCore\Tests\Fixtures\FakeInstalledPackages;
use Core45\VideoCore\Tests\TestCase;

/**
 * A shop with a Filament panel and the `auto` admin driver (Filament simulated, not installed), with the
 * Filament shops' customer dashboard as the sign route prefix.
 */
abstract class FilamentProfile extends TestCase
{
    protected function defineProfile($app): void
    {
        $app['config']->set('videocore.admin.driver', 'auto');
        $app['config']->set('videocore.player.prefix', 'dashboard');
        $app['config']->set('videocore.player.name', 'dashboard.videocore.');
        $app['config']->set('videocore.player.middleware', ['web', 'auth', 'verified']);
        $app['config']->set('videocore.admin.endpoints.prefix', 'admin/videocore-api');
        $app->singleton(InstalledPackages::class, static fn ($app): InstalledPackages => new FakeInstalledPackages($app, filamentPanel: true, dataTables: true));
    }
}
