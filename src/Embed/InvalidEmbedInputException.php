<?php

declare(strict_types=1);

namespace Core45\VideoCore\Embed;

use InvalidArgumentException;

/**
 * Thrown when the signer is given input it refuses to sign. The message never contains the secret.
 */
final class InvalidEmbedInputException extends InvalidArgumentException {}
