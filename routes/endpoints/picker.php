<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Admin\PickerSearchController;
use Illuminate\Support\Facades\Route;

/**
 * Picker data (name admin.videocore.picker.search). Loaded inside the admin.videocore. group of routes/admin.php.
 */
Route::get('picker/search', [PickerSearchController::class, 'search'])->name('picker.search');
