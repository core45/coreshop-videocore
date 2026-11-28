<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Customer\SignController;
use Illuminate\Support\Facades\Route;

/**
 * Customer player routes. Loaded inside the group of routes/customer.php; the full name is
 * `videocore.player.name` + `sign` (default customer.videocore.sign).
 */
Route::post('videocore/sign', SignController::class)->name('sign');
