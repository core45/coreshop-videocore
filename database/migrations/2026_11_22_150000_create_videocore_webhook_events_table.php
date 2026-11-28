<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhook events received from VideoCore (docs/webhooks.md). One row per signed, accepted event,
 * keyed by the event id from the signed body (`evt_<ulid>`), which VideoCore keeps for every
 * delivery and retry of the same event: the unique index is the replay and duplicate guard.
 * `outcome` is a string read as `Webhooks\WebhookOutcome` (no ENUM column). `details` holds the
 * validated quota fields of an account event as a short JSON string. Timestamps are UTC wall-clock
 * time, like the mirror's. Rows older than 30 days are pruned by the package schedule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videocore_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 100)->unique();
            $table->string('event_type', 100);
            $table->string('account_id', 36)->nullable();
            $table->string('video_id', 36)->nullable();
            $table->string('details', 500)->nullable();
            $table->string('outcome', 50);
            $table->timestamp('received_at')->index();
            $table->timestamp('processed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videocore_webhook_events');
    }
};
