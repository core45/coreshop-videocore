<?php

declare(strict_types=1);

namespace Core45\VideoCore\Enums;

/**
 * How lesson embeds are signed (config `videocore.sign.mode`).
 *
 * Auto signs locally when a signing secret is configured and asks VideoCore otherwise; Local and
 * Server never switch to the other way.
 */
enum SignMode: string
{
    case Auto = 'auto';
    case Local = 'local';
    case Server = 'server';

    /**
     * An unknown or missing value is treated as Auto.
     */
    public static function fromConfig(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom(strtolower(trim($value))) ?? self::Auto) : self::Auto;
    }
}
