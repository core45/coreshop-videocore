<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Profiles;

use Core45\VideoCore\Tests\TestCase;
use Mcamara\LaravelLocalization\LaravelLocalizationServiceProvider;

/**
 * The CoreShop 9 profile of docs/configuration.md: Blade admin, localized routes, staff middleware, the customer panel gate, the promo extra source and the CoreShop 9 permission tables.
 */
abstract class CoreShop9Profile extends TestCase
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [LaravelLocalizationServiceProvider::class, ...parent::getPackageProviders($app)];
    }

    protected function defineProfile($app): void
    {
        $config = $app['config'];
        $config->set('laravellocalization.supportedLocales', ['pl' => ['name' => 'Polish', 'script' => 'Latn', 'native' => 'polski', 'regional' => 'pl_PL']]);
        $config->set('laravellocalization.hideDefaultLocaleInURL', true);
        $config->set('videocore.localization', true);
        $config->set('videocore.admin.driver', 'blade');
        $config->set('videocore.admin.middleware', ['web', 'auth', 'verified', 'staffmember']);
        $config->set('videocore.admin.endpoints.middleware', ['web', 'auth', 'verified', 'staffmember']);
        $config->set('videocore.player.gate', 'customer_panel_access');
        $config->set('videocore.permissions.driver', 'coreshop9');
        $config->set('videocore.extra_sources', ['coreshop.promo_free_lesson_video_url' => 'videocore::library.used_in.types.promo']);
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        $this->loadMigrationsFrom(__DIR__.'/../Fixtures/coreshop9-migrations');
    }
}
