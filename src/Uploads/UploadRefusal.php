<?php

declare(strict_types=1);

namespace Core45\VideoCore\Uploads;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Symfony\Component\HttpFoundation\Response;

/**
 * A refusal of an upload endpoint: which translated message to show (a key of `videocore::uploads.reasons`),
 * which HTTP status the page endpoint answers with, and an optional retry delay. The server's own message
 * is never passed on, so nothing the API sent can reach the page.
 */
final readonly class UploadRefusal
{
    public function __construct(
        public string $reasonKey,
        public int $status,
        public ?int $retryAfterSeconds = null,
    ) {}

    public static function fromException(VideoCoreException $exception): self
    {
        if ($exception instanceof VideoCoreNotConfigured) {
            return new self('not_configured', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if ($exception instanceof VideoCoreUnavailable) {
            return new self('unreachable', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if (! $exception instanceof VideoCoreApiException) {
            return new self('unknown', Response::HTTP_BAD_GATEWAY);
        }

        $key = match ($exception->reason) {
            Reason::ApiKeyMissing, Reason::ApiKeyInvalid, Reason::ApiKeyRevoked, Reason::ApiKeyExpired => 'key_rejected',
            Reason::ApiKeyOwnerSuspended, Reason::ApiKeyOwnerNotMember => 'key_owner_problem',
            Reason::RateLimiterUnavailable, Reason::AccountUsageUnavailable => 'unavailable',
            Reason::TooManyOpenTickets,
            Reason::BillingInactive,
            Reason::NoCurrentBillingPeriod,
            Reason::AbilityMissing,
            Reason::AccountSuspended,
            Reason::InvalidOrigin,
            Reason::ValidationFailed,
            Reason::UploadNotResumable,
            Reason::VideoNotFound,
            Reason::RateLimited,
            Reason::Maintenance,
            Reason::ServerError => $exception->reason,
            default => 'unknown',
        };

        $status = match (true) {
            $exception->reason === Reason::VideoNotFound => Response::HTTP_NOT_FOUND,
            $exception->isRateLimited() => Response::HTTP_TOO_MANY_REQUESTS,
            $exception->status >= 500 => Response::HTTP_SERVICE_UNAVAILABLE,
            $exception->isKeyRejected() => Response::HTTP_BAD_GATEWAY,
            default => Response::HTTP_UNPROCESSABLE_ENTITY,
        };

        return new self($key, $status, $exception->retryAfterSeconds);
    }
}
