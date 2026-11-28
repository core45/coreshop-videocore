<?php

declare(strict_types=1);

namespace Core45\VideoCore\Attachment;

/**
 * What {@see VideoAttachment::normalize()} decided about one value.
 */
enum AttachmentStatus: string
{
    /** Empty value: the field is cleared. */
    case Cleared = 'cleared';

    /** Not a VideoCore URL (YouTube, Vimeo, other https): returned unchanged, the host's rules apply. */
    case External = 'external';

    /** A VideoCore video that is ready, stored in canonical form. */
    case Attached = 'attached';

    /** A VideoCore video that is still being prepared: stored, with a warning. */
    case AttachedProcessing = 'attached_processing';

    /** Must not be stored; the message says why. */
    case Refused = 'refused';
}
