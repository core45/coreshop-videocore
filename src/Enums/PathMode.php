<?php

declare(strict_types=1);

namespace Core45\VideoCore\Enums;

/**
 * Best-effort path restriction of an embed rule (API contract section 5). Unknown future values map
 * to Unknown.
 */
enum PathMode: string
{
    case Off = 'off';
    case Exact = 'exact';
    case Prefix = 'prefix';
    case Unknown = 'unknown';

    public static function fromApi(string $code): self
    {
        return self::tryFrom($code) ?? self::Unknown;
    }
}
