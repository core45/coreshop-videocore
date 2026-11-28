<?php

declare(strict_types=1);

namespace Core45\VideoCore\Enums;

/**
 * Layout of the embed code (API contract section 5). Unknown future values map to Unknown.
 */
enum EmbedSizing: string
{
    case Responsive = 'responsive';
    case Fixed = 'fixed';
    case Unknown = 'unknown';

    public static function fromApi(string $code): self
    {
        return self::tryFrom($code) ?? self::Unknown;
    }
}
