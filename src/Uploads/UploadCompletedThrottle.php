<?php

declare(strict_types=1);

namespace Core45\VideoCore\Uploads;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-admin ceiling on `uploads/completed`. Each call costs one `GET /videos/{id}` on the shop's shared API
 * key, so a looping script must not be able to use up the key's rate budget (and starve sync).
 * The limit is `videocore.uploads.completed_per_minute` (default 20); every attempt counts.
 */
final class UploadCompletedThrottle
{
    public const int DEFAULT_PER_MINUTE = 20;

    private const int WINDOW_SECONDS = 60;

    /**
     * Counts one attempt; returns the seconds to wait when the admin is over the limit, otherwise null.
     */
    public static function hit(int|string $userId): ?int
    {
        $key = 'videocore-upload-completed:'.$userId;
        $max = max(1, (int) config('videocore.uploads.completed_per_minute', self::DEFAULT_PER_MINUTE));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            return max(1, RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);

        return null;
    }
}
