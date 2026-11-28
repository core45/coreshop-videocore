<?php

declare(strict_types=1);

use Core45\VideoCore\Support\RouteGroups;

/*
|--------------------------------------------------------------------------
| VideoCore customer routes
|--------------------------------------------------------------------------
| Loaded by VideoCoreServiceProvider for every admin driver. Prefix `videocore.player.prefix` (default
| customer), name prefix `videocore.player.name` (default customer.videocore.), middleware
| `videocore.player.middleware` (default web, auth), inside the localized wrapper when
| `videocore.localization` is on. Files in routes/customer/*.php are loaded inside the group.
*/

RouteGroups::register(
    config('videocore.player.middleware', ['web', 'auth']),
    (string) config('videocore.player.prefix', 'customer'),
    (string) config('videocore.player.name', 'customer.videocore.'),
    static fn () => RouteGroups::requireAll(__DIR__.'/customer'),
);
