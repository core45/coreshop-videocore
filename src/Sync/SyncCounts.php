<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

/**
 * What one run did, for the console, the status partial and the stored state.
 */
final class SyncCounts
{
    public int $pages = 0;

    public int $created = 0;

    public int $updated = 0;

    public int $ignored = 0;

    public int $tombstones = 0;

    public int $candidates = 0;

    public int $confirmedDeleted = 0;

    public int $cleared = 0;

    public int $upserted = 0;

    public int $deferred = 0;

    public int $polled = 0;

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
