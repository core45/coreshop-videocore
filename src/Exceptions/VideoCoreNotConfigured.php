<?php

declare(strict_types=1);

namespace Core45\VideoCore\Exceptions;

/**
 * The URL or the API key is missing in config. Raised before any request is made.
 */
final class VideoCoreNotConfigured extends VideoCoreException
{
    /**
     * @param  list<string>  $missing  Config keys without a value, for example ['url', 'api_key'].
     */
    public function __construct(public readonly array $missing)
    {
        parent::__construct('VideoCore is not configured: missing '.implode(' and ', $missing).'.');
    }
}
