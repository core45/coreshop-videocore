<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

use Carbon\CarbonImmutable;

/**
 * The stored sync state, read-only. Timestamps are UTC.
 */
final readonly class SyncSnapshot
{
    /**
     * @param  array<string, mixed>  $counts
     */
    public function __construct(
        public ?string $accountId = null,
        public ?CarbonImmutable $watermark = null,
        public ?CarbonImmutable $lastRunAt = null,
        public ?CarbonImmutable $lastIncrementalAt = null,
        public ?CarbonImmutable $lastFullAt = null,
        public ?CarbonImmutable $lastSuccessAt = null,
        public ?string $lastError = null,
        public ?CarbonImmutable $lastErrorAt = null,
        public array $counts = [],
    ) {}
}
