<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests;

use Astrotomic\Translatable\TranslatableServiceProvider;
use Core45\VideoCore\Tests\Fixtures\Models\Post;
use Core45\VideoCore\Tests\Fixtures\Models\Product;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Tests\Fixtures\Models\Webinar;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPartElement;
use Core45\VideoCore\VideoCoreServiceProvider;
use Illuminate\Contracts\Config\Repository;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * The package under Testbench with the fixture shop: sqlite in memory, the shared CoreShop schema
 * (tests/Fixtures/migrations), the catalogue pointing at the fixture models, the Blade admin driver and
 * the `none` permission driver unless a profile ({@see Profiles}) says otherwise.
 */
abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            TranslatableServiceProvider::class,
            LivewireServiceProvider::class,
            VideoCoreServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        /** @var Repository $config */
        $config = $app['config'];

        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        $config->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $config->set('app.locale', 'pl');
        $config->set('translatable.locales', ['pl', 'en']);
        $config->set('translatable.fallback_locale', 'pl');
        $config->set('auth.providers.users.model', User::class);
        $config->set('view.paths', [__DIR__.'/Fixtures/views', ...(array) $config->get('view.paths', [])]);

        $config->set('videocore.admin.driver', 'blade');
        $config->set('videocore.permissions.driver', 'none');
        $config->set('videocore.lesson_access.release_service_candidates', []);

        foreach ([
            'webinar' => Webinar::class,
            'webinar_part' => WebinarPart::class,
            'webinar_part_element' => WebinarPartElement::class,
            'post' => Post::class,
            'product' => Product::class,
        ] as $type => $model) {
            $config->set("videocore.content.{$type}.model", $model);
        }

        $this->defineProfile($app);
    }

    /**
     * Profiles override this to change the configuration before the providers boot (routes are registered
     * in boot(), so a config change in a test comes too late for them).
     */
    protected function defineProfile($app): void {}

    /**
     * Livewire keeps the assets it rendered in static state; a real request starts clean, so every test must too.
     */
    protected function tearDown(): void
    {
        Livewire::flushState();

        parent::tearDown();
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }
}
