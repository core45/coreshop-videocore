<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/*
|--------------------------------------------------------------------------
| VideoCore admin routes
|--------------------------------------------------------------------------
| Loaded by VideoCoreServiceProvider. Mirrors the host's `admin.` group in routes/web.php: the web
| group, the localized wrapper (prefix and locale middleware) and then prefix admin, name prefix
| admin., middleware auth, verified, staffmember. Permissions are checked in the controllers.
|
| This file only defines the group. Every route lives in routes/admin/*.php (one file per area),
| each loaded inside the group below, so an area never needs to edit this file. The files are
| `require`d (never `require_once`) in alphabetical order, on every boot, so the application works
| without route caching, which the host forbids.
*/

Route::middleware('web')->group(function (): void {
    Route::group([
        'prefix' => LaravelLocalization::setLocale(),
        'middleware' => ['localeSessionRedirect', 'localizationRedirect', 'localeViewPath', 'localize'],
    ], function (): void {
        Route::group([
            'prefix' => 'admin/videocore',
            'as' => 'admin.videocore.',
            'middleware' => ['auth', 'verified', 'staffmember'],
        ], function (): void {
            $files = glob(__DIR__.'/admin/*.php') ?: [];
            sort($files);

            foreach ($files as $file) {
                require $file;
            }
        });
    });
});
