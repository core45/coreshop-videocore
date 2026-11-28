<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Filament\Resources;

use Core45\VideoCore\Tests\Fixtures\Models\Post;
use Filament\Resources\Resource;

/**
 * A post resource with an edit page only.
 */
final class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    public static function getPages(): array
    {
        return [
            'edit' => FixtureResourcePage::route('/{record}/edit'),
        ];
    }
}
