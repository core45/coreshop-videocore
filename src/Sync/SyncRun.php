<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

use Core45\VideoCore\Mirror\VideoMirror;

/**
 * The working context of one sync run: the mirror of the current account, the counters and an
 * optional time budget.
 */
final readonly class SyncRun
{
    public function __construct(
        public VideoMirror $mirror,
        public SyncCounts $counts,
        public bool $accountChanged,
        private ?float $deadline,
    ) {}

    public function budgetSpent(): bool
    {
        return $this->deadline !== null && microtime(true) >= $this->deadline;
    }
}
