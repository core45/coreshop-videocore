<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Filament;

use Core45\VideoCore\Filament\VideoCorePlugin;
use Core45\VideoCore\Tests\Fixtures\Filament\Resources\PostResource;
use Core45\VideoCore\Tests\Fixtures\Filament\Resources\WebinarResource;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * The shop's admin panel in the Filament tests: id `admin`, the VideoCore plugin registered explicitly, no
 * login (the tests act as a user directly).
 */
final class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->path('admin')
            ->default()
            ->resources([
                WebinarResource::class,
                PostResource::class,
            ])
            ->plugins([
                VideoCorePlugin::make()->navigationGroup('Media'),
            ]);
    }
}
