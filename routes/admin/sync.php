<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\SyncController;
use Illuminate\Support\Facades\Route;

/**
 * "Sync now": admin.videocore.sync.run.
 */
Route::post('sync/run', [SyncController::class, 'run'])->name('sync.run');
