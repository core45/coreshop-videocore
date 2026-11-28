<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;

/**
 * The outcome of one admin action on a video, independent of HTTP: a translated message, and for invalid
 * input the messages by field. `isLocalValidation` tells a controller that the package refused the input
 * before any API call (a validation error to throw), as opposed to the API refusing it (errors to show
 * with the old input and `message` as the page notice).
 */
final readonly class ActionResult
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    private function __construct(
        public ActionStatus $status,
        public ?string $message,
        public array $errors = [],
        public bool $isLocalValidation = false,
    ) {}

    public static function succeeded(string $message): self
    {
        return new self(ActionStatus::Succeeded, $message);
    }

    public static function refused(string $message): self
    {
        return new self(ActionStatus::Refused, $message);
    }

    public static function failed(VideoCoreException $exception): self
    {
        return new self(ActionStatus::Refused, ApiMessages::forException($exception));
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function invalid(array $errors): self
    {
        return new self(ActionStatus::Invalid, null, $errors, true);
    }

    /**
     * A 422 `validation_failed` answer mapped onto the form's fields (the `embed.` prefix dropped, anything
     * else under `general`); any other refusal becomes a page-level message.
     *
     * @param  list<string>  $fields
     */
    public static function fromFormFailure(VideoCoreException $exception, array $fields): self
    {
        if (! $exception instanceof VideoCoreApiException || ! $exception->is('validation_failed') || $exception->errors === []) {
            return self::failed($exception);
        }

        $messages = [];

        foreach ($exception->errors as $path => $texts) {
            $field = str_starts_with($path, 'embed.') ? substr($path, 6) : $path;
            $messages[in_array($field, $fields, true) ? $field : 'general'][] = $texts[0] ?? ApiMessages::forException($exception);
        }

        return new self(ActionStatus::Invalid, (string) __('videocore::videos.errors.validation_failed'), $messages);
    }

    /**
     * An API refusal of the input shown on the form's fields, without a page notice.
     *
     * @param  array<string, list<string>>  $errors
     */
    public static function rejectedInput(array $errors): self
    {
        return new self(ActionStatus::Invalid, null, $errors);
    }

    public function isSuccess(): bool
    {
        return $this->status === ActionStatus::Succeeded;
    }
}
