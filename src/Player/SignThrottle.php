<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-customer ceiling on sign requests (`videocore.sign.per_minute`, 60 by default). Every attempt counts,
 * refused ones included, so guessing subject ids is throttled too.
 */
final class SignThrottle
{
    private const int WINDOW_SECONDS = 60;

    /**
     * Counts one attempt; returns the seconds to wait when the customer is over the limit, otherwise null.
     */
    public static function hit(int|string $userId): ?int
    {
        $key = 'videocore-sign:'.$userId;
        $limit = max(1, (int) config('videocore.sign.per_minute', 60));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return max(1, RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);

        return null;
    }
}
