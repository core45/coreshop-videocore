<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Models\VideoCoreVideo;

/**
 * How a video that content refers to relates to this account's mirror.
 */
enum VideoBucket: string
{
    case Ready = 'ready';
    case NotReady = 'not_ready';
    case Failed = 'failed';
    case Archived = 'archived';
    case Deleted = 'deleted';
    case Unknown = 'unknown';

    public static function of(?VideoCoreVideo $video): self
    {
        if (! $video instanceof VideoCoreVideo) {
            return self::Unknown;
        }

        if ($video->isTombstone()) {
            return self::Deleted;
        }

        return match ($video->state) {
            VideoState::Ready => self::Ready,
            VideoState::Failed => self::Failed,
            VideoState::Archived => self::Archived,
            VideoState::Deleted => self::Deleted,
            default => self::NotReady,
        };
    }

    public function severity(): Severity
    {
        return match ($this) {
            self::Ready => Severity::Info,
            self::NotReady => Severity::Warning,
            default => Severity::Error,
        };
    }
}
