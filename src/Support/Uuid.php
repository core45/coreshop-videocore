<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

/**
 * The one definition of a VideoCore id: a canonical UUID (lower-case, dashed, no braces). The API contract
 * accepts only this form, so every id check in the package uses it.
 */
final class Uuid
{
    /** The bare pattern, for embedding in a larger expression or a route constraint. */
    public const string PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    /** The whole-string expression (`\A...\z`: a trailing newline does not match), for `regex:` rules. */
    public const string REGEX = '/\A'.self::PATTERN.'\z/';

    public static function isCanonical(mixed $value): bool
    {
        return is_string($value) && preg_match(self::REGEX, $value) === 1;
    }
}
