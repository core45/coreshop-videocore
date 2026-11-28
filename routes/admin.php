<?php

declare(strict_types=1);

use Core45\VideoCore\Support\RouteGroups;

/*
|--------------------------------------------------------------------------
| VideoCore Blade admin pages
|--------------------------------------------------------------------------
| Loaded by VideoCoreServiceProvider only for the `blade` admin driver. Prefix `videocore.admin.prefix`
| (default admin/videocore), name prefix admin.videocore., middleware `videocore.admin.middleware`, inside
| the localized wrapper when `videocore.localization` is on ({@see RouteGroups}). Permissions are checked in
| the controllers. Every route lives in routes/admin/*.php (one file per area).
*/

RouteGroups::register(
    config('videocore.admin.middleware', ['web', 'auth']),
    (string) config('videocore.admin.prefix', 'admin/videocore'),
    'admin.videocore.',
    static fn () => RouteGroups::requireAll(__DIR__.'/admin'),
);
