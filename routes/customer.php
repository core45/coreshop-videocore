<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/*
|--------------------------------------------------------------------------
| VideoCore customer routes
|--------------------------------------------------------------------------
| Loaded by VideoCoreServiceProvider. Mirrors the host's `customer.` group in routes/web.php: the web
| group, the localized wrapper (prefix and locale middleware) and then prefix customer, name prefix
| customer., middleware auth. Files in routes/customer/*.php are loaded inside the group (same rules
| as routes/admin.php), and name their routes `videocore.<area>.<action>` and their URIs
| `videocore/...`, so the full name is `customer.videocore.<area>.<action>`.
*/

Route::middleware('web')->group(function (): void {
    Route::group([
        'prefix' => LaravelLocalization::setLocale(),
        'middleware' => ['localeSessionRedirect', 'localizationRedirect', 'localeViewPath', 'localize'],
    ], function (): void {
        Route::group([
            'prefix' => 'customer',
            'as' => 'customer.',
            'middleware' => ['auth'],
        ], function (): void {
            $files = glob(__DIR__.'/customer/*.php') ?: [];
            sort($files);

            foreach ($files as $file) {
                require $file;
            }
        });
    });
});
