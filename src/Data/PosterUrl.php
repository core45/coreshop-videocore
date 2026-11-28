<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;
use SensitiveParameter;

/**
 * A fresh, short-lived presigned poster URL (contract section 7). It is a bearer link: use it at once,
 * never store it, never cache it, never put it on a customer-facing page. dump() and var_dump()
 * show it redacted.
 */
final readonly class PosterUrl
{
    public function __construct(
        #[SensitiveParameter]
        public string $url,
        public CarbonImmutable $validUntil,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['url'], Parse::timestamp($data['valid_until']));
    }

    /**
     * @return array{url: string, validUntil: CarbonImmutable}
     */
    public function __debugInfo(): array
    {
        return ['url' => '[redacted]', 'validUntil' => $this->validUntil];
    }
}
