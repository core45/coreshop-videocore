<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

enum ActionStatus: string
{
    /** The change was made (or a retry found it already made). */
    case Succeeded = 'succeeded';

    /** Nothing changed; `message` says why. */
    case Refused = 'refused';

    /** Nothing changed because of the input; `errors` holds messages by field. */
    case Invalid = 'invalid';
}
