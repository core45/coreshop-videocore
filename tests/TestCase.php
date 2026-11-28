<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests;

use Astrotomic\Translatable\TranslatableServiceProvider;
use Core45\VideoCore\VideoCoreServiceProvider;
use Mcamara\LaravelLocalization\LaravelLocalizationServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            LaravelLocalizationServiceProvider::class,
            TranslatableServiceProvider::class,
            VideoCoreServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }
}
