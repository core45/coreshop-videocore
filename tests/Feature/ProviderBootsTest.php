<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('merges the videocore config', function (): void {
    expect(config('videocore'))->toBeArray()->not->toBeEmpty();
});

it('registers the doctor and sync commands', function (): void {
    expect(array_keys(Artisan::all()))->toContain('videocore:doctor', 'videocore:sync', 'videocore:permissions');
});

it('runs the six package migrations', function (): void {
    expect(DB::table('migrations')->where('migration', 'like', '%videocore%')->count())->toBe(6)
        ->and(Schema::hasTable('videocore_videos'))->toBeTrue();
});
