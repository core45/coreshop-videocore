<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

/**
 * One place where the shop's content refers to a VideoCore video. `contentId` is null for the promo
 * config value; `editUrl` is the host admin edit page, null when the host has no such route.
 */
final readonly class UsedInReference
{
    public function __construct(
        public string $videoId,
        public ContentType $type,
        public ?int $contentId,
        public ?string $locale,
        public string $title,
        public ?string $editUrl,
    ) {}

    public function isLessonContext(): bool
    {
        return $this->type->isLessonContext();
    }

    public function isPublicContext(): bool
    {
        return ! $this->isLessonContext();
    }

    /**
     * The same content item in another locale counts once.
     */
    public function itemKey(): string
    {
        return $this->type->value.':'.($this->contentId ?? '-');
    }
}
