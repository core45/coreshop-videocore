<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\PosterController;
use Illuminate\Support\Facades\Route;

/**
 * Poster thumbnails: videocore.api.poster (a 302 to a fresh presigned URL, or a placeholder image).
 * Loaded inside the videocore.api. group of routes/endpoints.php.
 */
Route::get('library/videos/{video}/poster', [PosterController::class, 'show'])->name('poster');
