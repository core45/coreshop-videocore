<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Library\UsedInScanner;

/**
 * Asks the library area's scanner where a video is used and returns the page-facing shape: a label,
 * an admin link and whether the content is public (products, posts, the promo page) as opposed to
 * lessons behind an access check. Not final: tests bind a stub.
 */
class UsedInReferences
{
    /**
     * @return list<UsedInReference>
     */
    public function for(string $videoId): array
    {
        return array_map(
            static fn (array $item): UsedInReference => new UsedInReference($item['label'], $item['url'], $item['isPublic']),
            resolve(UsedInScanner::class)->forVideo($videoId),
        );
    }

    /**
     * @return list<UsedInReference>
     */
    public function publicFor(string $videoId): array
    {
        return array_values(array_filter($this->for($videoId), static fn (UsedInReference $reference): bool => $reference->isPublic));
    }
}
