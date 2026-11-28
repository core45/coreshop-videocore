<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\VideoActionsController;
use Core45\VideoCore\Http\Controllers\Admin\VideoDetailsController;
use Core45\VideoCore\Http\Controllers\Admin\VideoProtectionController;
use Core45\VideoCore\Http\Controllers\Admin\VideoRulesController;
use Core45\VideoCore\Http\Controllers\Admin\VideoShowController;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Support\Facades\Route;

/**
 * Video detail page and its actions: admin.videocore.library.show and admin.videocore.videos.*.
 * Loaded inside the admin.videocore. group of routes/admin.php. `{video}` is a canonical (lower-case)
 * VideoCore video id; anything else is not matched and ends in the host's normal 404.
 */
Route::where(['video' => Uuid::PATTERN])->group(function (): void {
    Route::get('videos/{video}', [VideoShowController::class, 'show'])->name('library.show');
    Route::get('videos/{video}/status', [VideoShowController::class, 'status'])->name('videos.status');

    Route::patch('videos/{video}/details', [VideoDetailsController::class, 'updateDetails'])->name('videos.details');
    Route::patch('videos/{video}/player', [VideoDetailsController::class, 'updatePlayer'])->name('videos.player');

    Route::post('videos/{video}/rules', [VideoRulesController::class, 'store'])->name('videos.rules.store');
    Route::post('videos/{video}/rules/shop-origins', [VideoRulesController::class, 'addShopOrigins'])->name('videos.rules.shop-origins');
    Route::delete('videos/{video}/rules/{rule}', [VideoRulesController::class, 'destroy'])->whereUuid('rule')->name('videos.rules.destroy');

    Route::patch('videos/{video}/protection', [VideoProtectionController::class, 'update'])->name('videos.protection');

    Route::post('videos/{video}/reprocess', [VideoActionsController::class, 'reprocess'])->name('videos.reprocess');
    Route::post('videos/{video}/archive', [VideoActionsController::class, 'archive'])->name('videos.archive');
    Route::delete('videos/{video}', [VideoActionsController::class, 'destroy'])->name('videos.destroy');
});
