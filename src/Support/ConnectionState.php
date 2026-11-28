<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

/**
 * The outcome of the live connection check shown on the Connection page.
 */
enum ConnectionState: string
{
    case Connected = 'connected';
    case BillingInactive = 'billing_inactive';
    case NotConfigured = 'not_configured';
    case KeyInvalid = 'key_invalid';
    case KeyRevoked = 'key_revoked';
    case KeyExpired = 'key_expired';
    case AccountSuspended = 'account_suspended';
    case KeyOwnerProblem = 'key_owner_problem';
    case AbilityMissing = 'ability_missing';
    case RateLimited = 'rate_limited';
    case Maintenance = 'maintenance';
    case UsageUnavailable = 'usage_unavailable';
    case Unreachable = 'unreachable';
    case UnexpectedError = 'unexpected_error';

    /**
     * Bootstrap 4 alert class.
     */
    public function alertClass(): string
    {
        return match ($this) {
            self::Connected => 'alert-success',
            self::BillingInactive,
            self::RateLimited,
            self::Maintenance,
            self::UsageUnavailable,
            self::Unreachable => 'alert-warning',
            default => 'alert-danger',
        };
    }

    /**
     * Whether the account details can be shown.
     */
    public function hasAccount(): bool
    {
        return $this === self::Connected || $this === self::BillingInactive;
    }
}
