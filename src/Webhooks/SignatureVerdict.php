<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

/**
 * The result of checking one request's signature. Every case but `Valid` is answered with a bare
 * 401; the value is logged (never the header, the secret or the body) to tell causes apart.
 */
enum SignatureVerdict: string
{
    case Valid = 'valid';
    case MissingHeader = 'missing_header';
    case MalformedTimestamp = 'malformed_timestamp';
    case OutsideTolerance = 'outside_tolerance';
    case MalformedSignature = 'malformed_signature';
    case Mismatch = 'mismatch';
}
