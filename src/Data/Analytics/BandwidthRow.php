<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * One bucket of GET /analytics/bandwidth. `partial` is true for a month only partly in the range.
 */
final readonly class BandwidthRow
{
    public function __construct(
        public string $period,
        public string $firstDay,
        public string $lastDay,
        public int $transferBytes,
        public bool $partial,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            period: (string) $data['period'],
            firstDay: (string) $data['first_day'],
            lastDay: (string) $data['last_day'],
            transferBytes: (int) $data['transfer_bytes'],
            partial: (bool) $data['partial'],
        );
    }
}
