<?php

declare(strict_types=1);

namespace Core45\VideoCore\Mirror;

/**
 * What VideoMirror did with an item or a tombstone.
 */
enum ApplyOutcome: string
{
    /** A row did not exist and was created. */
    case Created = 'created';

    /** The row was replaced from the item (or marked deleted by the tombstone). */
    case Updated = 'updated';

    /** Older than the stored row, or an attempt to revive a deleted video: nothing changed. */
    case Ignored = 'ignored';
}
