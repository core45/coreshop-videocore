<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Sync\SyncStateStore;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Which VideoCore account the library shows. The authority is `GET /account` (cached by the client). The id
 * is remembered in the cache (six hours) and durably in the sync state table, each together with a SHA-256
 * fingerprint of the API key that confirmed it, so pages that must not call the API (the table's JSON)
 * still know the account after a cache clear. A value confirmed under another key counts as unknown, and
 * there is no fallback to mirror rows: an unknown account stays unknown.
 */
final class CurrentAccount
{
    private const string CACHE_KEY = 'videocore.library.account_id';

    private const int REMEMBER_SECONDS = 21600;

    public static function remember(string $accountId): void
    {
        $fingerprint = SyncStateStore::currentKeyFingerprint();

        self::cache($accountId, $fingerprint);

        try {
            resolve(SyncStateStore::class)->rememberAccount($accountId, $fingerprint);
        } catch (Throwable) {
            // The durable copy is best effort; the cache still holds the value.
        }
    }

    /**
     * The account id from the API, or null when it cannot be read (not configured, unreachable, refused).
     */
    public static function fromApi(VideoCoreApi $api): ?string
    {
        try {
            $accountId = $api->account()->accountId;
        } catch (VideoCoreException) {
            return null;
        }

        self::remember($accountId);

        return $accountId;
    }

    /**
     * The account seen last under the currently configured key, without any API call. Null when nothing is
     * remembered or the remembered account was confirmed under a different key.
     */
    public static function lastKnown(): ?string
    {
        $fingerprint = SyncStateStore::currentKeyFingerprint();
        $remembered = Cache::get(self::CACHE_KEY);

        if (is_array($remembered) && is_string($remembered['account_id'] ?? null) && $remembered['account_id'] !== '' && ($remembered['fingerprint'] ?? null) === $fingerprint) {
            return $remembered['account_id'];
        }

        $durable = resolve(SyncStateStore::class)->knownAccount($fingerprint);

        if ($durable !== null) {
            self::cache($durable, $fingerprint);
        }

        return $durable;
    }

    private static function cache(string $accountId, ?string $fingerprint): void
    {
        Cache::put(self::CACHE_KEY, ['account_id' => $accountId, 'fingerprint' => $fingerprint], self::REMEMBER_SECONDS);
    }
}
