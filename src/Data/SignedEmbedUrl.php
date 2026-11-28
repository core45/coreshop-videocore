<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Carbon\CarbonImmutable;
use SensitiveParameter;

/**
 * The answer of POST /videos/{videoId}/signed-embed (docs/api/v1-signed-embed.md): a ready-to-use
 * player URL carrying the signature. It is a bearer value until it expires: use it at once, never
 * store, cache or log it. dump() and var_dump() show the URL redacted.
 */
final readonly class SignedEmbedUrl
{
    public function __construct(
        #[SensitiveParameter]
        public string $embedUrl,
        public CarbonImmutable $expiresAt,
        public string $origin,
        public bool $addressBound,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['embed_url'],
            Parse::timestamp($data['expires_at']),
            (string) $data['origin'],
            (bool) $data['address_bound'],
        );
    }

    /**
     * @return array{embedUrl: string, expiresAt: CarbonImmutable, origin: string, addressBound: bool}
     */
    public function __debugInfo(): array
    {
        return ['embedUrl' => '[redacted]', 'expiresAt' => $this->expiresAt, 'origin' => $this->origin, 'addressBound' => $this->addressBound];
    }
}
