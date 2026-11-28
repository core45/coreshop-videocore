<?php

declare(strict_types=1);

namespace Core45\VideoCore\Uploads;

use Illuminate\Support\Facades\RateLimiter;

/**
 * The shop's own ceiling on upload tickets per admin, on top of the API's limits (30 tickets a minute per
 * key, 10 open tickets per key). A stuck script that requests tickets in a loop stops here after
 * MAX_PER_MINUTE attempts instead of using up the account's open-ticket budget. Every attempt counts,
 * whether VideoCore then accepts it or not.
 */
final class UploadTicketThrottle
{
    public const int MAX_PER_MINUTE = 6;

    private const int WINDOW_SECONDS = 60;

    /**
     * Counts one attempt; returns the seconds to wait when the admin is over the limit, otherwise null.
     */
    public static function hit(int|string $userId): ?int
    {
        $key = 'videocore-upload-ticket:'.$userId;

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_MINUTE)) {
            return max(1, RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);

        return null;
    }
}
