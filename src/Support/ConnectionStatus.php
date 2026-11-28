<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Enums\EntitlementState;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;

/**
 * View model of the live connection check. check() never throws: every failure of the client
 * becomes a ConnectionState with the few details a person needs, and never a stack trace.
 */
final readonly class ConnectionStatus
{
    public function __construct(
        public ConnectionState $state,
        public ?Account $account = null,
        public ?int $httpStatus = null,
        public ?string $reason = null,
        public ?string $serverMessage = null,
        public ?string $requestId = null,
        public ?int $retryAfterSeconds = null,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {}

    public static function check(VideoCoreApi $api): self
    {
        try {
            $account = $api->account();
        } catch (VideoCoreNotConfigured) {
            return new self(ConnectionState::NotConfigured);
        } catch (VideoCoreUnavailable) {
            return new self(ConnectionState::Unreachable);
        } catch (VideoCoreApiException $exception) {
            return self::fromApiException($exception);
        }

        return new self(
            $account->entitlement === EntitlementState::BillingInactive
                ? ConnectionState::BillingInactive
                : ConnectionState::Connected,
            account: $account,
        );
    }

    private static function fromApiException(VideoCoreApiException $exception): self
    {
        $state = match ($exception->reason) {
            Reason::ApiKeyMissing, Reason::ApiKeyInvalid => ConnectionState::KeyInvalid,
            Reason::ApiKeyRevoked => ConnectionState::KeyRevoked,
            Reason::ApiKeyExpired => ConnectionState::KeyExpired,
            Reason::AccountSuspended => ConnectionState::AccountSuspended,
            Reason::ApiKeyOwnerSuspended, Reason::ApiKeyOwnerNotMember => ConnectionState::KeyOwnerProblem,
            Reason::AbilityMissing => ConnectionState::AbilityMissing,
            Reason::RateLimited => ConnectionState::RateLimited,
            Reason::Maintenance => ConnectionState::Maintenance,
            Reason::AccountUsageUnavailable => ConnectionState::UsageUnavailable,
            default => self::byStatus($exception->status),
        };

        return new self(
            state: $state,
            httpStatus: $exception->status,
            reason: $exception->reason,
            serverMessage: $exception->getMessage(),
            requestId: $exception->requestId,
            retryAfterSeconds: $exception->retryAfterSeconds,
            actionLabel: $exception->actionLabel,
            actionUrl: $exception->actionUrl,
        );
    }

    /**
     * An unknown reason is treated by its HTTP status (contract section 1, Versioning).
     */
    private static function byStatus(int $status): ConnectionState
    {
        return match (true) {
            $status === 401 => ConnectionState::KeyInvalid,
            $status === 429 => ConnectionState::RateLimited,
            default => ConnectionState::UnexpectedError,
        };
    }
}
