<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

/**
 * Content that points at a video which cannot play: it is not in the mirror (`status` is
 * {@see self::MISSING}) or the mirror holds it as deleted, failed or archived (`status` is that state code).
 */
final readonly class BrokenReference
{
    public const string MISSING = 'missing';

    /**
     * @param  list<UsedInReference>  $references
     */
    public function __construct(
        public string $videoId,
        public string $status,
        public array $references,
    ) {}

    public function isMissing(): bool
    {
        return $this->status === self::MISSING;
    }
}
