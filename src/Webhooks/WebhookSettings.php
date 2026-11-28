<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

/**
 * Reads the webhook receiver settings from `config('videocore.webhooks')` with defaults, so a missing
 * key never breaks. The secrets are only ever handed to {@see WebhookSignatureVerifier}; nothing
 * here logs or renders them.
 */
final class WebhookSettings
{
    public const string DEFAULT_PATH = 'videocore/webhook';

    public const string RATE_LIMITER = 'videocore-webhooks';

    /** The sender's window (VideoCore `config/api.php` `webhooks.signature_tolerance_seconds`), both ways. */
    public const int DEFAULT_TOLERANCE_SECONDS = 300;

    public const int DEFAULT_MAX_BODY_BYTES = 262144;

    public const int DEFAULT_PER_MINUTE = 600;

    public const int DEFAULT_API_TIMEOUT_SECONDS = 5;

    /** Upper bound of `api_timeout`, so the reclaim threshold stays below the sender's first retry. */
    public const int MAX_API_TIMEOUT_SECONDS = 10;

    /** Added to the refresh's worst-case run time before a `pending` row counts as stuck. */
    public const int STUCK_MARGIN_SECONDS = 10;

    /**
     * The reclaim threshold never exceeds this. The sender's first retry comes 60 s ± 20 % after a failed
     * attempt, never early, so at least 48 s later; 3 s are left for whole-second timestamps and arrival.
     */
    public const int STUCK_CEILING_SECONDS = 45;

    public const int RETENTION_DAYS = 30;

    public static function enabled(): bool
    {
        return filter_var(config('videocore.webhooks.enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Whether the endpoint answers at all: enabled and a current secret set.
     */
    public static function active(): bool
    {
        return self::enabled() && self::currentSecret() !== null;
    }

    public static function path(): string
    {
        $path = trim((string) config('videocore.webhooks.path', self::DEFAULT_PATH), '/');

        return $path === '' ? self::DEFAULT_PATH : $path;
    }

    /**
     * The secrets a signature may match: the current one, then the previous one during a rotation.
     *
     * @return list<string>
     */
    public static function secrets(): array
    {
        return array_values(array_filter(
            [self::currentSecret(), self::filled(config('videocore.webhooks.previous_secret'))],
            static fn (?string $secret): bool => $secret !== null,
        ));
    }

    public static function toleranceSeconds(): int
    {
        return max(1, (int) config('videocore.webhooks.tolerance_seconds', self::DEFAULT_TOLERANCE_SECONDS));
    }

    public static function maxBodyBytes(): int
    {
        return max(1024, (int) config('videocore.webhooks.max_body_bytes', self::DEFAULT_MAX_BODY_BYTES));
    }

    public static function perMinute(): int
    {
        return max(1, (int) config('videocore.webhooks.per_minute', self::DEFAULT_PER_MINUTE));
    }

    /**
     * The request timeout of the one API call a video event makes, never above `videocore.timeout`, and
     * between 1 and {@see self::MAX_API_TIMEOUT_SECONDS} seconds.
     */
    public static function apiTimeoutSeconds(): int
    {
        return min(self::MAX_API_TIMEOUT_SECONDS, max(1, (int) config('videocore.webhooks.api_timeout', self::DEFAULT_API_TIMEOUT_SECONDS)));
    }

    /**
     * How long a `pending` row must have been claimed before a redelivery of its event may take it over.
     *
     * The refresh is one `GET /videos/{id}` that the transport tries at most twice, each attempt bounded
     * by {@see self::apiTimeoutSeconds()} (connect time included), with a wait of at most
     * `videocore.retry.max_wait_seconds` (at least 1 s) in between: that worst case plus
     * {@see self::STUCK_MARGIN_SECONDS}, so a refresh that is genuinely still running is not run twice.
     * Capped at {@see self::STUCK_CEILING_SECONDS}, so the sender's earliest first retry (48 s) always
     * qualifies. With the defaults (5 s, 2 s): 2 × 5 + 2 + 10 = 22 s.
     */
    public static function stuckAfterSeconds(): int
    {
        $retryWait = max(1, (int) config('videocore.retry.max_wait_seconds', 2));

        return min(self::STUCK_CEILING_SECONDS, 2 * self::apiTimeoutSeconds() + $retryWait + self::STUCK_MARGIN_SECONDS);
    }

    private static function currentSecret(): ?string
    {
        return self::filled(config('videocore.webhooks.secret'));
    }

    private static function filled(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
