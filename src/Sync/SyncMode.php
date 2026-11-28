<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

/**
 * Which kind of sync run: incremental from the watermark (contract section 14 step 1), or the full
 * reconciliation (step 3).
 */
enum SyncMode: string
{
    case Incremental = 'incremental';
    case Full = 'full';
}
