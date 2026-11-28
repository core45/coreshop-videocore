<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use Core45\VideoCore\Library\ContentType;

/**
 * One URL found in a content column (or the promo config value). `videoId` and `canonical` are set for a
 * VideoCore URL; `vendor` is `vimeo` or `youtube` for a URL of another video host; `foreignHost` is set
 * for a link shaped like a VideoCore embed on a host other than the configured `videocore.url` (stored
 * while the package was unconfigured, or another platform), which the package neither checks nor
 * rewrites; `isInvalidEmbed` is true for a link on the configured VideoCore host that is not a valid embed
 * address (a port, userinfo, an upper-case id, a trailing slash, a path prefix), which is neither checked
 * nor rewritten either. `url` has its `vc_*` parameters removed, so a report can never show a signature.
 */
final readonly class StoredUrl
{
    /**
     * @param  list<string>  $reasons  why a VideoCore URL is not canonical, empty when it is
     */
    public function __construct(
        public ContentType $type,
        public ?int $contentId,
        public ?string $locale,
        public string $title,
        public string $url,
        public ?string $videoId = null,
        public ?string $canonical = null,
        public ?string $vendor = null,
        public array $reasons = [],
        public string $original = '',
        public ?string $foreignHost = null,
        public bool $isInvalidEmbed = false,
    ) {}

    public function isCanonical(): bool
    {
        return $this->reasons === [];
    }

    public function rowKey(): string
    {
        return $this->type->value.':'.($this->contentId ?? '-').':'.($this->locale ?? '-');
    }
}
