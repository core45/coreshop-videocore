<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use Core45\VideoCore\Library\UsedInReference;

/**
 * One VideoCore video that content refers to, with its classification and every reference.
 */
final readonly class VideoEntry
{
    /**
     * @param  list<UsedInReference>  $references
     * @param  array<string, string>  $urls  stored URL (no `vc_*` parameters) by reference key `type:id:locale`
     */
    public function __construct(
        public string $videoId,
        public VideoBucket $bucket,
        public ?string $title,
        public bool $isProtected,
        public array $references,
        public array $urls,
    ) {}

    public function hasLessonReferences(): bool
    {
        return array_any($this->references, static fn (UsedInReference $reference): bool => $reference->isLessonContext());
    }

    public function hasPublicReferences(): bool
    {
        return array_any($this->references, static fn (UsedInReference $reference): bool => $reference->isPublicContext());
    }

    public function isUsedInBothContexts(): bool
    {
        return $this->hasLessonReferences() && $this->hasPublicReferences();
    }

    public function isProtectedOnPublicContent(): bool
    {
        return $this->isProtected && $this->hasPublicReferences();
    }

    public function urlOf(UsedInReference $reference): string
    {
        return $this->urls[$reference->type->value.':'.($reference->contentId ?? '-').':'.($reference->locale ?? '-')] ?? '';
    }
}
