<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The account the library last confirmed with the API, kept durably (a `cache:clear` must not make the
 * offline library forget it), together with a SHA-256 fingerprint of the API key that confirmed it. When
 * the configured key no longer matches the fingerprint the value is treated as unknown. Separate from
 * `account_id`, which the sync uses to detect an account change and purge the mirror.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videocore_sync_state', function (Blueprint $table): void {
            $table->string('known_account_id', 36)->nullable()->after('account_id');
            $table->string('known_key_fingerprint', 64)->nullable()->after('known_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('videocore_sync_state', function (Blueprint $table): void {
            $table->dropColumn(['known_account_id', 'known_key_fingerprint']);
        });
    }
};
