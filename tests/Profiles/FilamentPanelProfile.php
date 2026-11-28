<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Profiles;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Core45\VideoCore\Tests\Fixtures\Filament\Resources\PostResource;
use Core45\VideoCore\Tests\Fixtures\Filament\Resources\WebinarResource;
use Core45\VideoCore\Tests\Fixtures\Filament\TestPanelProvider;
use Core45\VideoCore\Tests\TestCase;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\QueryBuilder\QueryBuilderServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Kirschbaum\PowerJoins\PowerJoinsServiceProvider;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;

/**
 * A shop with a real Filament 5 panel (`admin`) that registers the VideoCore plugin, the `auto` admin
 * driver and the real package detection (nothing simulated). The tests act as a user and call the pages
 * through Livewire, so the panel needs no login.
 */
abstract class FilamentPanelProfile extends TestCase
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        $providers = parent::getPackageProviders($app);
        $videoCore = array_pop($providers);

        return [
            ...$providers,
            BladeCaptureDirectiveServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            PowerJoinsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            QueryBuilderServiceProvider::class,
            FilamentServiceProvider::class,
            TestPanelProvider::class,
            $videoCore,
        ];
    }

    protected function defineProfile($app): void
    {
        $app['config']->set('videocore.admin.driver', 'auto');
        $app['config']->set('videocore.admin.endpoints.prefix', 'admin/videocore-api');
        $app['config']->set('videocore.admin.filament.resources', [
            'webinar' => WebinarResource::class,
            'post' => PostResource::class,
            'product' => 'App\\Filament\\Resources\\Products\\ProductResource',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
    }
}
