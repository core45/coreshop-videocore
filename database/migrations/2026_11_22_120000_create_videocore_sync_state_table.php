<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sync state of the video mirror: one row (id 1) holding the watermark and the outcome of the last
 * runs. A table rather than the cache so a deploy, a cache flush or a `cache:clear` never loses the
 * watermark, and so the doctor and the library page can read it without a running scheduler.
 * Timestamps are UTC wall-clock time, like the mirror's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videocore_sync_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('account_id', 36)->nullable();
            $table->timestamp('watermark')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('last_incremental_at')->nullable();
            $table->timestamp('last_full_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->json('counts')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videocore_sync_state');
    }
};
