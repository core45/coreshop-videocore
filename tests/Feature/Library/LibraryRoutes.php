<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Feature\Library;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Yajra\DataTables\DataTablesServiceProvider;

/**
 * Registers stand-in host edit pages so "used in" links can be built.
 */
final class LibraryRoutes
{
    public static function register(): void
    {
        // The base test case does not register the DataTables provider the Blade library table needs.
        app()->register(DataTablesServiceProvider::class);

        // The library page puts its table script in the `scripts` section, so the layout must yield it.
        View::addLocation(__DIR__.'/views');
        config(['videocore.admin.blade.layout' => 'layouts.library-admin']);

        foreach (['webinars', 'webinar-parts', 'webinar-part-elements', 'posts', 'products'] as $segment) {
            Route::get('host-admin/'.$segment.'/{id}/edit', static fn (): string => 'edit')->name('admin.'.$segment.'.edit');
        }

        Route::get('login', static fn (): string => 'login')->name('login');

        Route::getRoutes()->refreshNameLookups();
    }
}
