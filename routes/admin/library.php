<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\LibraryController;
use Core45\VideoCore\Http\Controllers\Admin\PosterController;
use Illuminate\Support\Facades\Route;

/**
 * Library and video pages (names admin.videocore.library.*; the index route is admin.videocore.library.index).
 * Loaded inside the admin.videocore. group of routes/admin.php. The video detail route
 * (admin.videocore.library.show) is defined by the video page area in its own file.
 */
Route::get('library', [LibraryController::class, 'index'])->name('library.index');
Route::get('library/data', [LibraryController::class, 'data'])->name('library.data');
Route::get('library/videos/{video}/poster', [PosterController::class, 'show'])->name('library.poster');
