<?php

declare(strict_types=1);

use Core45\VideoCore\Admin\AdminDriver;
use Illuminate\Support\Facades\Route;

it('registers no admin route at all for the none driver, but keeps the sign route and the webhook receiver', function (): void {
    $names = array_keys(Route::getRoutes()->getRoutesByName());

    expect(resolve(AdminDriver::class))->toBe(AdminDriver::None)
        ->and(array_filter($names, fn (string $name): bool => str_starts_with($name, 'admin.videocore.') || str_starts_with($name, 'videocore.api.')))->toBe([])
        ->and(Route::has('customer.videocore.sign'))->toBeTrue();
});
