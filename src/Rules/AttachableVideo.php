<?php

declare(strict_types=1);

namespace Core45\VideoCore\Rules;

use Closure;
use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Attachment\VideoAttachment;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates a video field of a host form (`iframe.*`, `video.*`): refuses a VideoCore video that must not be
 * stored in this context. Other URLs pass untouched; the host's own rules decide about them.
 */
final readonly class AttachableVideo implements ValidationRule
{
    public function __construct(private AttachmentContext $context) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return;
        }

        if (! is_string($value)) {
            $fail((string) __('videocore::attachment.input.invalid_type'));

            return;
        }

        $result = resolve(VideoAttachment::class)->normalize($value, $this->context);

        if ($result->isRefused()) {
            $fail((string) $result->message);
        }
    }
}
