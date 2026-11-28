<?php

declare(strict_types=1);

namespace Core45\VideoCore\Exceptions;

/**
 * A listing never ended: the API repeated a cursor, returned an empty page with a next cursor, or
 * went past the page cap (`videocore.sync.max_pages`). Raised instead of looping forever.
 */
final class VideoCorePagingException extends VideoCoreException {}
