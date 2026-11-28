<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

enum SyncOutcome: string
{
    /** The run finished; the watermark moved. */
    case Completed = 'completed';

    /** Stopped early (rate limit, maintenance, time budget); the next run resumes. */
    case Partial = 'partial';

    /** Could not run (not configured, key refused, account suspended, server unreachable, ...). */
    case Failed = 'failed';

    /** Another run holds the lock. */
    case Skipped = 'skipped';
}
