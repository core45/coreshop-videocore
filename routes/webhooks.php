<?php

declare(strict_types=1);

use Core45\VideoCore\Http\Controllers\Webhooks\WebhookController;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Support\Facades\Route;

/**
 * The VideoCore webhook receiver. Loaded at the top level by VideoCoreServiceProvider: outside the
 * localized group and outside the `web` group (no session, cookies, CSRF or auth), and without a
 * throttle: the controller limits only requests that fail verification, after the size cap and the
 * signature check. Always registered, so a disabled receiver answers its own bare 404 instead of
 * falling through to the host's catch-all page route.
 */
Route::post(WebhookSettings::path(), WebhookController::class)
    ->name('videocore.webhooks.receive');
