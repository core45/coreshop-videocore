<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\UploadCompletedController;
use Core45\VideoCore\Http\Controllers\Admin\UploadTicketController;
use Illuminate\Support\Facades\Route;

/**
 * Upload modal endpoints: videocore.api.uploads.ticket and videocore.api.uploads.completed.
 * Loaded inside the videocore.api. group of routes/endpoints.php.
 */
Route::post('uploads/ticket', [UploadTicketController::class, 'store'])->name('uploads.ticket');
Route::post('uploads/completed', [UploadCompletedController::class, 'store'])->name('uploads.completed');
