<?php

declare(strict_types=1);

namespace Core45\VideoCore\Exceptions;

/**
 * No HTTP answer was received: timeout, DNS failure, refused connection or TLS failure.
 */
final class VideoCoreUnavailable extends VideoCoreException
{
    public function __construct(string $message, public readonly string $causeClass = '')
    {
        parent::__construct($message);
    }
}
