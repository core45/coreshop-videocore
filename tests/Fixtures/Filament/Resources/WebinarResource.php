<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Filament\Resources;

use Core45\VideoCore\Tests\Fixtures\Models\Webinar;
use Filament\Resources\Resource;

/**
 * The shops' webinar resource, reduced to the pages the "used in" links point at.
 */
final class WebinarResource extends Resource
{
    protected static ?string $model = Webinar::class;

    public static function getPages(): array
    {
        return [
            'edit' => FixtureResourcePage::route('/{record}/edit'),
            'parts' => FixtureResourcePage::route('/{record}/parts'),
            'parts.elements' => FixtureResourcePage::route('/{record}/parts/{part}/elements'),
        ];
    }
}
