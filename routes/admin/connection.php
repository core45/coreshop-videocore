<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\ConnectionController;
use Illuminate\Support\Facades\Route;

/**
 * Connection page: admin.videocore.connection and admin.videocore.connection.check.
 */
Route::get('connection', [ConnectionController::class, 'show'])->name('connection');
Route::post('connection/check', [ConnectionController::class, 'check'])->name('connection.check');
