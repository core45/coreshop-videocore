<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Customer\SignController;
use Illuminate\Support\Facades\Route;

/**
 * Customer player routes. Loaded inside the customer. group of routes/customer.php (web, localized, auth).
 */
Route::post('videocore/sign', SignController::class)->name('videocore.sign');
