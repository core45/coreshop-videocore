<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reads and writes the single sync state row (table `videocore_sync_state`, id 1).
 */
final class SyncStateStore
{
    public const string TABLE = 'videocore_sync_state';

    private const array DATES = ['watermark', 'last_run_at', 'last_incremental_at', 'last_full_at', 'last_success_at', 'last_error_at'];

    private ?bool $hasKnownColumns = null;

    /**
     * SHA-256 of the configured API key, or null when no key is configured. The key itself is never stored.
     */
    public static function currentKeyFingerprint(): ?string
    {
        $key = config('videocore.api_key');

        return is_string($key) && $key !== '' ? hash('sha256', $key) : null;
    }

    public function available(): bool
    {
        try {
            return Schema::hasTable(self::TABLE);
        } catch (Throwable) {
            return false;
        }
    }

    public function snapshot(): SyncSnapshot
    {
        if (! $this->available()) {
            return new SyncSnapshot;
        }

        $row = DB::table(self::TABLE)->where('id', 1)->first();

        if ($row === null) {
            return new SyncSnapshot;
        }

        $counts = is_string($row->counts) ? json_decode($row->counts, true) : null;

        return new SyncSnapshot(
            accountId: $row->account_id,
            watermark: $this->read($row->watermark),
            lastRunAt: $this->read($row->last_run_at),
            lastIncrementalAt: $this->read($row->last_incremental_at),
            lastFullAt: $this->read($row->last_full_at),
            lastSuccessAt: $this->read($row->last_success_at),
            lastError: $row->last_error,
            lastErrorAt: $this->read($row->last_error_at),
            counts: is_array($counts) ? $counts : [],
        );
    }

    /**
     * @param  array<string, mixed>  $changes  Column => value; dates may be CarbonInterface, `counts` an array.
     */
    public function update(array $changes): void
    {
        $values = $this->knownAccountChanges($changes);

        foreach ($changes as $column => $value) {
            if (in_array($column, self::DATES, true) && $value instanceof CarbonInterface) {
                $value = CarbonImmutable::instance($value)->utc()->format('Y-m-d H:i:s');
            }

            if ($column === 'counts' && is_array($value)) {
                $value = json_encode($value, JSON_THROW_ON_ERROR);
            }

            $values[$column] = $value;
        }

        $now = CarbonImmutable::now()->utc()->format('Y-m-d H:i:s');

        if (DB::table(self::TABLE)->where('id', 1)->exists()) {
            DB::table(self::TABLE)->where('id', 1)->update($values + ['updated_at' => $now]);

            return;
        }

        DB::table(self::TABLE)->insert($values + ['id' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }

    /**
     * Remembers the account the API confirmed under the key with this fingerprint.
     */
    public function rememberAccount(string $accountId, ?string $fingerprint): void
    {
        if (! $this->available() || ! $this->knownColumnsExist()) {
            return;
        }

        $row = DB::table(self::TABLE)->where('id', 1)->first(['known_account_id', 'known_key_fingerprint']);

        if ($row !== null && $row->known_account_id === $accountId && $row->known_key_fingerprint === $fingerprint) {
            return;
        }

        $this->update(['known_account_id' => $accountId, 'known_key_fingerprint' => $fingerprint]);
    }

    /**
     * The durably remembered account, only when it was confirmed under the key with this fingerprint.
     */
    public function knownAccount(?string $fingerprint): ?string
    {
        try {
            if (! $this->available() || ! $this->knownColumnsExist()) {
                return null;
            }

            $row = DB::table(self::TABLE)->where('id', 1)->first(['known_account_id', 'known_key_fingerprint']);
        } catch (Throwable) {
            return null;
        }

        if ($row === null || ! is_string($row->known_account_id) || $row->known_account_id === '' || $row->known_key_fingerprint !== $fingerprint) {
            return null;
        }

        return $row->known_account_id;
    }

    /**
     * A sync that bound an account or finished successfully has just talked to the API under the current
     * key, so it also refreshes the durable known account.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function knownAccountChanges(array $changes): array
    {
        if (! $this->knownColumnsExist()) {
            return [];
        }

        $accountId = $changes['account_id'] ?? null;

        if (! is_string($accountId) && ($changes['last_success_at'] ?? null) !== null) {
            $accountId = DB::table(self::TABLE)->where('id', 1)->value('account_id');
        }

        if (! is_string($accountId) || $accountId === '') {
            return [];
        }

        return ['known_account_id' => $accountId, 'known_key_fingerprint' => self::currentKeyFingerprint()];
    }

    private function knownColumnsExist(): bool
    {
        try {
            return $this->hasKnownColumns ??= Schema::hasColumn(self::TABLE, 'known_account_id');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Forgets everything about the previous account's progress and binds the state to a new one.
     */
    public function reset(string $accountId): void
    {
        $this->update([
            'account_id' => $accountId,
            'watermark' => null,
            'last_incremental_at' => null,
            'last_full_at' => null,
            'last_success_at' => null,
            'last_error' => null,
            'last_error_at' => null,
            'counts' => null,
        ]);
    }

    private function read(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'UTC') : null;
    }
}
