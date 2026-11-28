<?php

declare(strict_types=1);

namespace Core45\VideoCore\Exceptions;

use RuntimeException;

/**
 * Base of every error the package raises while talking to VideoCore. Catch this to handle all of
 * them; catch a subclass to tell them apart. No subclass ever carries the API key.
 */
abstract class VideoCoreException extends RuntimeException {}
