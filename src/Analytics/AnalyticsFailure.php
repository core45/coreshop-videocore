<?php

declare(strict_types=1);

namespace Core45\VideoCore\Analytics;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;

/**
 * View model of an analytics call that failed. Built from a caught VideoCoreException at the controller
 * edge; it carries only what a person may see (never the API key, never a stack trace).
 *
 * `kind` is one of: not_configured, ability_missing, key_rejected, rate_limited, unreachable,
 * invalid_filter, other. Field problems of `invalid_filter` are kept per filter field.
 */
final readonly class AnalyticsFailure
{
    /** The filter fields the filter bar can show a message for. */
    public const array FILTER_FIELDS = ['range', 'from', 'to', 'video_id', 'by', 'page', 'per_page'];

    /**
     * @param  array<string, list<string>>  $fieldErrors  Filter field => messages (invalid_filter only).
     */
    public function __construct(
        public string $kind,
        public ?int $retryAfterSeconds = null,
        public ?string $requestId = null,
        public array $fieldErrors = [],
    ) {}

    public static function fromException(VideoCoreException $exception): self
    {
        if ($exception instanceof VideoCoreNotConfigured) {
            return new self('not_configured');
        }

        if ($exception instanceof VideoCoreUnavailable) {
            return new self('unreachable');
        }

        if (! $exception instanceof VideoCoreApiException) {
            return new self('other');
        }

        return match (true) {
            $exception->reason === Reason::AbilityMissing => new self('ability_missing', requestId: $exception->requestId),
            $exception->isKeyRejected() => new self('key_rejected', requestId: $exception->requestId),
            $exception->isRateLimited() => new self('rate_limited', $exception->retryAfterSeconds, $exception->requestId),
            $exception->reason === Reason::InvalidRange => new self('invalid_filter', requestId: $exception->requestId, fieldErrors: self::rangeErrors($exception)),
            $exception->reason === Reason::VideoNotFound,
            $exception->reason === Reason::VideoFilterNotSupported => new self('invalid_filter', requestId: $exception->requestId, fieldErrors: ['video_id' => [(string) __('videocore::analytics.failure.fields.'.$exception->reason)]]),
            $exception->reason === Reason::ValidationFailed => new self('invalid_filter', requestId: $exception->requestId, fieldErrors: self::validationErrors($exception)),
            default => new self('other', requestId: $exception->requestId),
        };
    }

    public static function unknown(): self
    {
        return new self('other');
    }

    public function isFilterProblem(): bool
    {
        return $this->kind === 'invalid_filter';
    }

    /**
     * @return list<string>
     */
    public function errorsFor(string $field): array
    {
        return $this->fieldErrors[$field] ?? [];
    }

    /**
     * Messages of fields the filter bar has no input for, shown with the alert.
     *
     * @return list<string>
     */
    public function otherErrors(): array
    {
        $other = [];

        foreach ($this->fieldErrors as $field => $messages) {
            if (! in_array($field, self::FILTER_FIELDS, true)) {
                array_push($other, ...$messages);
            }
        }

        return $other;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function rangeErrors(VideoCoreApiException $exception): array
    {
        $errors = self::validationErrors($exception);

        return $errors !== [] ? $errors : ['range' => [(string) __('videocore::analytics.failure.fields.invalid_range')]];
    }

    /**
     * Keeps the API's field messages, grouped under the top-level field name ("video_ids.0" => "video_ids").
     *
     * @return array<string, list<string>>
     */
    private static function validationErrors(VideoCoreApiException $exception): array
    {
        $errors = [];

        foreach ($exception->errors as $field => $messages) {
            $top = explode('.', (string) $field)[0];
            $top = $top === 'video_ids' ? 'video_id' : $top;

            foreach ($messages as $message) {
                $errors[$top][] = (string) $message;
            }
        }

        return $errors;
    }
}
