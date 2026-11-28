<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Core45\VideoCore\Enums\VideoState;

/**
 * One page of `GET /videos`. A `data` row whose state is `deleted` is a Tombstone (contract section
 * 5), every other row is a full Video, `embed_rules` included. `nextCursor` is null on the last page.
 */
final readonly class VideoPage
{
    /**
     * @param  list<Video>  $items
     * @param  list<Tombstone>  $tombstones
     */
    public function __construct(
        public array $items,
        public array $tombstones,
        public ?string $nextCursor,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $items = [];
        $tombstones = [];

        foreach ($data['data'] as $row) {
            if (($row['state'] ?? null) === VideoState::Deleted->value) {
                $tombstones[] = Tombstone::fromArray($row);
            } else {
                $items[] = Video::fromArray($row);
            }
        }

        return new self($items, $tombstones, Parse::nullableString($data['next_cursor'] ?? null));
    }

    public function hasMore(): bool
    {
        return $this->nextCursor !== null;
    }
}
