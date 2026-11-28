<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data;

use Core45\VideoCore\Enums\EmbedSizing;

/**
 * The `embed` object of a video (contract section 5). `enabled` is read-only in v1.
 */
final readonly class EmbedOptions
{
    public function __construct(
        public bool $enabled,
        public bool $requireSignedEmbed,
        public EmbedSizing $sizing,
        public int $width,
        public int $height,
        public bool $autoplay,
        public bool $mute,
        public bool $loop,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            enabled: (bool) $data['enabled'],
            requireSignedEmbed: (bool) $data['require_signed_embed'],
            sizing: EmbedSizing::fromApi((string) $data['sizing']),
            width: (int) $data['width'],
            height: (int) $data['height'],
            autoplay: (bool) $data['autoplay'],
            mute: (bool) $data['mute'],
            loop: (bool) $data['loop'],
        );
    }
}
