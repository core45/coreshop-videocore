<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\UploadCompletedController;
use Core45\VideoCore\Http\Controllers\Admin\UploadTicketController;
use Illuminate\Support\Facades\Route;

/**
 * Upload modal and ticket endpoints (names admin.videocore.uploads.*).
 * Loaded inside the admin.videocore. group of routes/admin.php.
 */
Route::post('uploads/ticket', [UploadTicketController::class, 'store'])->name('uploads.ticket');
Route::post('uploads/completed', [UploadCompletedController::class, 'store'])->name('uploads.completed');
