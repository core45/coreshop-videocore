<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who holds a webhook event and since when (docs/webhooks.md, "Stuck rows and the poll").
 * `claimed_at` (UTC wall-clock time) is set when a delivery claims or takes over the event and when its
 * refresh starts; the reclaim rule reads it, so `received_at` stays the time of first receipt.
 * `claim_token` is a random string written with every claim and cleared when the refresh starts, so a
 * refresh job queued for an older claim does nothing. Both are null on rows written before this
 * migration; the reclaim rule then falls back to `received_at`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videocore_webhook_events', function (Blueprint $table): void {
            $table->timestamp('claimed_at')->nullable()->after('received_at');
            $table->string('claim_token', 26)->nullable()->after('claimed_at');
        });
    }

    public function down(): void
    {
        Schema::table('videocore_webhook_events', function (Blueprint $table): void {
            $table->dropColumn(['claimed_at', 'claim_token']);
        });
    }
};
