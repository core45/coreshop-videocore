<?php

declare(strict_types=1);

use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\Checks\CoreShop9ProfileCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;

function coreShop9ProfileDoctor(): CheckResult
{
    return resolve(CoreShop9ProfileCheck::class)->run(resolve(DoctorContext::class));
}

it('skips shops that do not use the coreshop9 permission driver', function (): void {
    expect(coreShop9ProfileDoctor()->status)->toBe(CheckStatus::Skip);
});

it('warns a CoreShop 9 shop on the generic defaults about the gate and the staff middleware', function (): void {
    config(['videocore.permissions.driver' => 'coreshop9']);

    $result = coreShop9ProfileDoctor();

    expect($result->status)->toBe(CheckStatus::Warn)
        ->and($result->detail)->toContain('videocore.player.gate is null')
        ->toContain('staffmember is in neither')
        ->toContain('docs/configuration.md');
});

it('passes once the gate is set and staffmember is in one of the middleware lists', function (string $list): void {
    config([
        'videocore.permissions.driver' => 'coreshop9',
        'videocore.player.gate' => 'customer_panel_access',
        'videocore.'.$list => ['web', 'auth', 'verified', 'staffmember'],
    ]);

    expect(coreShop9ProfileDoctor()->status)->toBe(CheckStatus::Ok);
})->with(['admin.middleware', 'admin.endpoints.middleware']);

it('still warns about the gate alone', function (): void {
    config(['videocore.permissions.driver' => 'coreshop9', 'videocore.admin.middleware' => ['web', 'auth', 'staffmember']]);

    $result = coreShop9ProfileDoctor();

    expect($result->status)->toBe(CheckStatus::Warn)
        ->and($result->detail)->toContain('videocore.player.gate')
        ->not->toContain('staffmember is in neither');
});
