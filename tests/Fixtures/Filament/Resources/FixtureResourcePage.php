<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Filament\Resources;

use Filament\Resources\Pages\Page;

/**
 * A resource page that only has to exist for its route; it is never rendered.
 */
final class FixtureResourcePage extends Page
{
    protected static string $resource = WebinarResource::class;
}
