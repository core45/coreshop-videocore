<?php

declare(strict_types=1);

namespace Core45\VideoCore\Filament\Support;

use Core45\VideoCore\Enums\VideoState;

/**
 * The Filament colour of a video state badge, shared by the library table, the video page and the picker.
 */
final class StateColor
{
    public static function for(VideoState $state): string
    {
        return match ($state) {
            VideoState::Ready => 'success',
            VideoState::Failed => 'danger',
            VideoState::Processing, VideoState::Queued, VideoState::Validating, VideoState::Uploading => 'warning',
            default => 'gray',
        };
    }
}
