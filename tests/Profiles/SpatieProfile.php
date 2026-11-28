<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Profiles;

use Core45\VideoCore\Tests\TestCase;
use Spatie\Permission\PermissionServiceProvider;

/**
 * A shop on spatie/laravel-permission (the Filament shops), with the `spatie` permission driver.
 */
abstract class SpatieProfile extends TestCase
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [PermissionServiceProvider::class, ...parent::getPackageProviders($app)];
    }

    protected function defineProfile($app): void
    {
        $app['config']->set('videocore.permissions.driver', 'spatie');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        $this->loadMigrationsFrom(__DIR__.'/../Fixtures/spatie-migrations');
    }
}
