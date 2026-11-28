<?php

declare(strict_types=1);

namespace Core45\VideoCore\Attachment;

/**
 * The outcome for one value. `value` is what the host should store (canonical for a VideoCore video, the
 * input unchanged otherwise, empty when cleared); for a refusal it is the input, which must not be stored.
 */
final readonly class AttachmentResult
{
    public function __construct(
        public AttachmentStatus $status,
        public string $value,
        public ?string $videoId = null,
        public ?string $message = null,
    ) {}

    public function isAllowed(): bool
    {
        return $this->status !== AttachmentStatus::Refused;
    }

    public function isRefused(): bool
    {
        return $this->status === AttachmentStatus::Refused;
    }

    public function isVideoCore(): bool
    {
        return $this->videoId !== null;
    }

    public function hasWarning(): bool
    {
        return $this->status === AttachmentStatus::AttachedProcessing;
    }
}
