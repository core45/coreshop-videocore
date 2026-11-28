<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;

/**
 * Turns an API failure into a specific translated message (contract section 13). Branches on the
 * reason code, never on the server's message. A reason this client has no sentence for gets the
 * generic message plus the code, so the owner can quote it. Only a code of lower-case letters, digits
 * and underscores is quoted; any other is shown as `unknown`, so the server can never put markup or
 * prose into the message.
 */
final class ApiMessages
{
    /**
     * Reason code => key under `videocore::videos.errors`.
     *
     * @var array<string, string>
     */
    private const array KEYS = [
        Reason::VideoNotFound => 'video_not_found',
        Reason::AlreadyDeleted => 'already_deleted',
        Reason::AlreadyArchived => 'already_archived',
        Reason::SigningSecretMissing => 'signing_secret_missing',
        Reason::NoSource => 'no_source',
        Reason::VideoNotFailed => 'video_not_failed',
        Reason::EmbedRuleExists => 'embed_rule_exists',
        Reason::EmbedRuleNotFound => 'embed_rule_not_found',
        Reason::InvalidOrigin => 'invalid_origin',
        Reason::ValidationFailed => 'validation_failed',
        Reason::AbilityMissing => 'ability_missing',
        Reason::AccountSuspended => 'account_suspended',
        Reason::BillingInactive => 'billing_inactive',
        Reason::ApiKeyMissing => 'key_rejected',
        Reason::ApiKeyInvalid => 'key_rejected',
        Reason::ApiKeyRevoked => 'key_rejected',
        Reason::ApiKeyExpired => 'key_rejected',
        Reason::ApiKeyOwnerSuspended => 'key_owner',
        Reason::ApiKeyOwnerNotMember => 'key_owner',
        Reason::RateLimited => 'rate_limited',
        Reason::RateLimiterUnavailable => 'maintenance',
        Reason::AccountUsageUnavailable => 'maintenance',
        Reason::Maintenance => 'maintenance',
        Reason::ServerError => 'server_error',
    ];

    /** A reason code as the contract defines them: lower-case letters, digits and underscores. */
    private const string REASON_CODE = '/^[a-z0-9_]{1,64}$/';

    public static function forException(VideoCoreException $exception): string
    {
        if ($exception instanceof VideoCoreNotConfigured) {
            return __('videocore::videos.errors.not_configured');
        }

        if ($exception instanceof VideoCoreUnavailable) {
            return __('videocore::videos.errors.unavailable');
        }

        if ($exception instanceof VideoCoreApiException) {
            $key = self::KEYS[$exception->reason] ?? null;

            if ($key !== null) {
                return __('videocore::videos.errors.'.$key, ['seconds' => $exception->retryAfterSeconds ?? 0]);
            }

            return __('videocore::videos.errors.generic', [
                'reason' => preg_match(self::REASON_CODE, $exception->reason) === 1 ? $exception->reason : 'unknown',
                'status' => $exception->status,
            ]);
        }

        return __('videocore::videos.errors.generic', ['reason' => 'unknown', 'status' => 0]);
    }
}
