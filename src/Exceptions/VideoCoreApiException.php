<?php

declare(strict_types=1);

namespace Core45\VideoCore\Exceptions;

use Core45\VideoCore\Api\Reason;

/**
 * Every non-2xx answer of the API (contract section 3), or a 2xx answer that is not a contract
 * success body (reason Reason::UnrecognisedResponse).
 *
 * The message is the server's English message, safe to show to the shop owner but never stable:
 * branch on $reason, and on $status for a reason this client does not know.
 */
final class VideoCoreApiException extends VideoCoreException
{
    /**
     * @param  array<string, list<string>>  $errors  Field path => messages; only on 422 validation_failed.
     * @param  array<string, string>  $headers  Response headers, lower-case names, first value each.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $reason,
        string $message,
        public readonly ?string $requestId = null,
        public readonly array $errors = [],
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?string $actionLabel = null,
        public readonly ?string $actionUrl = null,
        public readonly array $headers = [],
    ) {
        parent::__construct($message, $status);
    }

    /**
     * Builds an error as the API would send it. Used by the fake; the status defaults to the one
     * contract section 13 gives the reason.
     *
     * @param  array<string, list<string>>  $errors
     */
    public static function forReason(string $reason, ?string $message = null, ?int $status = null, array $errors = [], ?int $retryAfterSeconds = null): self
    {
        return new self(
            status: $status ?? Reason::STATUS[$reason] ?? 500,
            reason: $reason,
            message: $message ?? 'VideoCore refused the request ('.$reason.').',
            errors: $errors,
            retryAfterSeconds: $retryAfterSeconds,
        );
    }

    public function is(string $reason): bool
    {
        return $this->reason === $reason;
    }

    /**
     * The key itself is not accepted: missing, malformed, unknown, revoked or expired. Never retry.
     */
    public function isKeyRejected(): bool
    {
        return $this->status === 401;
    }

    public function isRateLimited(): bool
    {
        return $this->status === 429;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
