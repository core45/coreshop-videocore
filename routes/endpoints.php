<?php

declare(strict_types=1);

use Core45\VideoCore\Support\RouteGroups;

/*
|--------------------------------------------------------------------------
| VideoCore admin endpoints (driver-neutral)
|--------------------------------------------------------------------------
| Loaded by VideoCoreServiceProvider for the `blade` and `filament` admin drivers: the JSON and redirect
| endpoints the upload modal, the picker and the poster thumbnails call. Prefix
| `videocore.admin.endpoints.prefix`, name prefix videocore.api., middleware
| `videocore.admin.endpoints.middleware`. Permissions are checked inside each endpoint.
*/

RouteGroups::register(
    config('videocore.admin.endpoints.middleware', ['web', 'auth']),
    (string) config('videocore.admin.endpoints.prefix', 'admin/videocore'),
    'videocore.api.',
    static fn () => RouteGroups::requireAll(__DIR__.'/endpoints'),
);
