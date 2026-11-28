<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\PickerSearchController;
use Illuminate\Support\Facades\Route;

/**
 * Picker data: videocore.api.picker.search. Loaded inside the videocore.api. group of routes/endpoints.php.
 */
Route::get('picker/search', [PickerSearchController::class, 'search'])->name('picker.search');
