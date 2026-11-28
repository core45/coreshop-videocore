<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Shop-wide ceiling on sign requests that VideoCore signs (`videocore.sign.server_per_minute`, 100 by
 * default). Every server signature is one `POST /videos/{id}/signed-embed` on the shop's key, and VideoCore
 * allows 120 of those a minute per key and 300 calls a minute in all, so a few customers at their own
 * per-customer limit could otherwise block playback for everyone and starve the sync and the admin pages.
 *
 * Counted only for a request that already passed the access rule, just before the API call. Local signing
 * makes no API call and is never counted. The counter lives in the default cache store, so several web
 * hosts share it only when they share that store.
 */
final class ServerSignThrottle
{
    public const string KEY = 'videocore-sign-server';

    public const int DEFAULT_PER_MINUTE = 100;

    private const int WINDOW_SECONDS = 60;

    /**
     * Counts one server signature; returns the seconds to wait when the shop is over the limit, otherwise null.
     */
    public static function hit(): ?int
    {
        $limit = max(1, (int) config('videocore.sign.server_per_minute', self::DEFAULT_PER_MINUTE));

        if (RateLimiter::tooManyAttempts(self::KEY, $limit) || RateLimiter::hit(self::KEY, self::WINDOW_SECONDS) > $limit) {
            return max(1, RateLimiter::availableIn(self::KEY));
        }

        return null;
    }
}
