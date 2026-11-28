<?php

declare(strict_types=1);

namespace Core45\VideoCore\Contracts;

use Illuminate\Console\Scheduling\Schedule;

/**
 * A scheduled task of the package. Put a class implementing this interface in `src/Schedule`: the
 * service provider discovers it, tags it `videocore.schedule` and calls schedule() when the host's
 * Schedule is resolved, so no area ever edits the provider or the host's console routes.
 */
interface ScheduledTask
{
    public function schedule(Schedule $schedule): void;
}
