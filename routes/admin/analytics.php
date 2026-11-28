<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\AnalyticsDimensionController;
use Core45\VideoCore\Http\Controllers\Admin\AnalyticsOverviewController;
use Core45\VideoCore\Http\Controllers\Admin\AnalyticsReportController;
use Illuminate\Support\Facades\Route;

/**
 * Analytics pages (names admin.videocore.analytics.*; the landing route is admin.videocore.analytics.index).
 * Loaded inside the admin.videocore. group of routes/admin.php. Every page is a GET; filters live in the query string.
 */
Route::prefix('analytics')->name('analytics.')->group(function (): void {
    Route::get('/', [AnalyticsOverviewController::class, 'index'])->name('index');
    Route::get('videos', [AnalyticsReportController::class, 'videos'])->name('videos');
    Route::get('engagement', [AnalyticsReportController::class, 'engagement'])->name('engagement');
    Route::get('retention', [AnalyticsReportController::class, 'retention'])->name('retention');
    Route::get('regions', [AnalyticsDimensionController::class, 'regions'])->name('regions');
    Route::get('devices', [AnalyticsDimensionController::class, 'devices'])->name('devices');
    Route::get('sources', [AnalyticsDimensionController::class, 'sources'])->name('sources');
    Route::get('dates', [AnalyticsReportController::class, 'dates'])->name('dates');
    Route::get('bandwidth', [AnalyticsReportController::class, 'bandwidth'])->name('bandwidth');
});
