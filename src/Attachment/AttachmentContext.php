<?php

declare(strict_types=1);

namespace Core45\VideoCore\Attachment;

use Core45\VideoCore\Library\ContentType;

/**
 * Where a video is about to be stored: lesson content (webinar, part, element: shown only to customers who
 * own the webinar) or public content (product, post, promo page). The type and id only serve messages.
 */
final readonly class AttachmentContext
{
    public function __construct(
        public bool $isLesson,
        public ?ContentType $type = null,
        public ?int $contentId = null,
    ) {}

    public static function lesson(?ContentType $type = null, ?int $contentId = null): self
    {
        return new self(true, $type, $contentId);
    }

    public static function public(?ContentType $type = null, ?int $contentId = null): self
    {
        return new self(false, $type, $contentId);
    }

    public static function forType(ContentType $type, ?int $contentId = null): self
    {
        return new self($type->isLessonContext(), $type, $contentId);
    }

    /**
     * From the word the picker component uses: `lesson`, or anything else (public, the safe default).
     */
    public static function fromName(string $name, ?ContentType $type = null, ?int $contentId = null): self
    {
        return new self($name === 'lesson', $type, $contentId);
    }

    public function name(): string
    {
        return $this->isLesson ? 'lesson' : 'public';
    }
}
