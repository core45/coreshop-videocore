<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Core45\VideoCore\Support\PermissionInstaller;
use Core45\VideoCore\Sync\SyncStateStore;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures as Fixtures;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    app()->setLocale('en');
});

it('installs nothing with the none driver, is idempotent and reports a missing ability on the Gate', function (): void {
    $installer = new PermissionInstaller;

    expect($installer->install())->toBe(['created' => [], 'granted' => 0])
        ->and($installer->install())->toBe(['created' => [], 'granted' => 0])
        ->and($installer->problems())->toBe(['missing' => PermissionInstaller::PERMISSIONS, 'unheld' => []]);

    Fixtures::grantAdminPermissions();

    expect($installer->problems())->toBe(['missing' => [], 'unheld' => []]);
});

it('reports only the ability the shop has not defined', function (): void {
    Gate::define('videocore_access', static fn (): bool => true);

    expect((new PermissionInstaller)->problems())->toBe(['missing' => ['videocore_manage'], 'unheld' => []]);
});

it('runs videocore:permissions without creating anything and says nothing was missing once the abilities exist', function (): void {
    expect(Artisan::call('videocore:permissions'))->toBe(0)
        ->and(Artisan::output())->toContain('videocore_access')->toContain('videocore_manage');

    Fixtures::grantAdminPermissions();

    expect(Artisan::call('videocore:permissions'))->toBe(0)
        ->and(Artisan::output())->toContain('Nothing was missing');
});

it('fails the doctor while an ability is not defined on the Gate, naming the fix, and passes once both are', function (): void {
    Fixtures::configure();
    CarbonImmutable::setTestNow('2026-11-22T14:00:00Z');
    app(SyncStateStore::class)->update(['last_success_at' => CarbonImmutable::now()->subMinutes(2)]);
    Http::fake(['*' => Http::response(Fixtures::fixture('account'), 200, ['Date' => CarbonImmutable::now()->utc()->format('D, d M Y H:i:s').' GMT'])]);

    $missingCode = Artisan::call('videocore:doctor');
    $missing = Artisan::output();

    Fixtures::grantAdminPermissions();
    $healthyCode = Artisan::call('videocore:doctor');
    $healthy = Artisan::output();
    CarbonImmutable::setTestNow();

    expect($missingCode)->toBe(1)
        ->and($missing)->toContain('FAIL  Admin permissions: missing videocore_access, videocore_manage')
        ->toContain('define both abilities on the Gate')
        ->and($healthyCode)->toBe(0)
        ->and($healthy)->toContain('OK    Admin permissions: videocore_access and videocore_manage are granted')
        ->not->toContain('FAIL');
});
