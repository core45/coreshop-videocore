<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('merges the videocore config', function (): void {
    expect(config('videocore'))->toBeArray()->not->toBeEmpty();
});

it('registers the doctor and sync commands', function (): void {
    expect(array_keys(Artisan::all()))->toContain('videocore:doctor', 'videocore:sync');
});

it('runs the six package migrations', function (): void {
    // The permissions migration extends the host's permission tables, so stand in for them.
    Schema::create('permissions', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('permission_role', function (Blueprint $table): void {
        $table->unsignedBigInteger('role_id');
        $table->unsignedBigInteger('permission_id');
    });

    $this->artisan('migrate')->assertExitCode(0);

    expect(DB::table('migrations')->where('migration', 'like', '%videocore%')->count())->toBe(6)
        ->and(Schema::hasTable('videocore_videos'))->toBeTrue();
});
