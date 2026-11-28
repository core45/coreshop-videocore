<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Profiles;

use Core45\VideoCore\Support\InstalledPackages;
use Core45\VideoCore\Tests\Fixtures\FakeInstalledPackages;
use Core45\VideoCore\Tests\TestCase;

/**
 * A shop without Filament, yajra DataTables, spatie/laravel-permission and mcamara/laravel-localization, on every `auto` default.
 */
abstract class BareProfile extends TestCase
{
    protected function defineProfile($app): void
    {
        $app['config']->set('videocore.admin.driver', 'auto');
        $app['config']->set('videocore.permissions.driver', 'auto');
        $app->singleton(InstalledPackages::class, static fn ($app): InstalledPackages => new FakeInstalledPackages($app));
    }
}
