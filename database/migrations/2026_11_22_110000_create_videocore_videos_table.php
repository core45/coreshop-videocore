<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The local mirror of the account's VideoCore videos (docs/architecture.md, "The mirror").
 *
 * Timestamps that come from the API (`remote_updated_at`, `deleted_at_remote`) are stored as UTC
 * wall-clock time with whole seconds, whatever the application time zone (see the UtcTimestamp
 * cast). The table's own Eloquent `created_at` and `updated_at` follow the
 * application time zone instead, unlike the API timestamps and the sync state table, which are UTC.
 * Nothing compares the two families. There is deliberately no poster URL column and nothing that could hold a signed URL.
 * `state` is a plain string holding the server's raw code, so a state this client does not know
 * yet is kept as it came.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videocore_videos', function (Blueprint $table): void {
            $table->id();
            $table->string('account_id', 36)->index();
            $table->string('video_id', 36);
            $table->string('title', 255)->nullable();
            $table->string('state', 50);
            $table->decimal('duration_seconds', 12, 3)->nullable();
            $table->unsignedBigInteger('source_bytes')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->boolean('has_poster')->default(false);
            $table->boolean('require_signed_embed')->default(false);
            $table->boolean('embed_enabled')->default(true);
            $table->text('failure_reason')->nullable();
            $table->json('embed_rules');
            $table->timestamp('remote_updated_at');
            $table->timestamp('deleted_at_remote')->nullable();
            $table->timestamp('synced_at');
            $table->timestamps();

            $table->unique(['account_id', 'video_id']);
            $table->index(['account_id', 'remote_updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videocore_videos');
    }
};
