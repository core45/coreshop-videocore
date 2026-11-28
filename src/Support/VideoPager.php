<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use Carbon\CarbonInterface;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\VideoPage;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Exceptions\VideoCorePagingException;
use Generator;

/**
 * Walks every page of `GET /videos` the way the contract demands (section 7): each follow-up request
 * resends exactly the `state`, `q` and `updated_since` of the first one together with the cursor, the
 * cursor is passed through untouched and never decoded, and paging stops when `next_cursor` is null.
 *
 * A listing that never ends is an error, not a loop: more pages than `videocore.sync.max_pages`
 * (default 1000), a cursor seen before, or an empty page that still offers a next cursor throw a
 * VideoCorePagingException.
 */
final readonly class VideoPager
{
    public const int DEFAULT_MAX_PAGES = 1000;

    public function __construct(private VideoCoreApi $api) {}

    /**
     * @return Generator<int, VideoPage>
     *
     * @throws VideoCorePagingException
     */
    public function pages(
        ?VideoState $state = null,
        ?string $query = null,
        ?CarbonInterface $updatedSince = null,
        ?int $limit = null,
    ): Generator {
        $cursor = null;
        $seen = [];
        $maxPages = max(1, (int) config('videocore.sync.max_pages', self::DEFAULT_MAX_PAGES));

        for ($count = 1; ; $count++) {
            $page = $this->api->listVideos($state, $query, $updatedSince, $cursor, $limit);

            yield $page;

            $cursor = $page->nextCursor;

            if ($cursor === null) {
                return;
            }

            if ($page->items === [] && $page->tombstones === []) {
                throw new VideoCorePagingException('VideoCore listing returned an empty page with a next cursor.');
            }

            if (isset($seen[$cursor])) {
                throw new VideoCorePagingException('VideoCore listing repeated a cursor.');
            }

            if ($count >= $maxPages) {
                throw new VideoCorePagingException('VideoCore listing went past '.$maxPages.' pages.');
            }

            $seen[$cursor] = true;
        }
    }
}
