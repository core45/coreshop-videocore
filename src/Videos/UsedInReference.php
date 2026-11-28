<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

/**
 * One place in the shop's content that uses a video: a label for people, an optional admin link, and
 * whether the content is public (products, posts, the promo page) as opposed to lessons behind an
 * access check.
 */
final readonly class UsedInReference
{
    public function __construct(
        public string $label,
        public ?string $url,
        public bool $isPublic,
    ) {}
}
