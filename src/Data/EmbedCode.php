<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

/**
 * The embed code of a video (contract section 8): the player URL and the iframe snippet.
 */
final readonly class EmbedCode
{
    public function __construct(
        public string $url,
        public string $html,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['url'], (string) $data['html']);
    }
}
