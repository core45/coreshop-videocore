<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * The range the figures were computed for (contract section 10). Whole UTC days, both ends inclusive.
 */
final readonly class AnalyticsRange
{
    public function __construct(
        public string $preset,
        public string $from,
        public string $to,
        public int $days,
        public bool $adjusted,
    ) {}

    /**
     * @param  array{preset: string, from: string, to: string, days: int, adjusted: bool}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            preset: (string) $data['preset'],
            from: (string) $data['from'],
            to: (string) $data['to'],
            days: (int) $data['days'],
            adjusted: (bool) $data['adjusted'],
        );
    }
}
