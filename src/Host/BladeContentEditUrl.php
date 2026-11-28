<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Core45\VideoCore\Contracts\ContentEditUrl;
use Core45\VideoCore\Library\ContentType;
use Illuminate\Support\Facades\Route;

/**
 * Edit links of a Blade admin: the route names in `videocore.admin.blade.edit_routes` (by default the
 * CoreShop names `admin.webinars.edit` and so on), called with the content id. A name the shop does not
 * define yields no link.
 */
final class BladeContentEditUrl implements ContentEditUrl
{
    public function for(ContentType $type, int $contentId): ?string
    {
        $route = config('videocore.admin.blade.edit_routes.'.$type->value);

        if (! is_string($route) || $route === '' || ! Route::has($route)) {
            return null;
        }

        return route($route, $contentId);
    }
}
