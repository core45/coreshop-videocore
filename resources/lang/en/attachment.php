<?php

declare(strict_types=1);

/**
 * Messages of the video attachment rules (namespace videocore::attachment).
 */
return [
    'unknown_video' => 'This VideoCore video is not in the library. Run a sync on the Videos page and try again.',
    'deleted' => 'This VideoCore video has been deleted and can no longer be used.',
    'failed' => 'This VideoCore video failed to process and cannot be played. Reprocess it in VideoCore or choose another one.',
    'archived' => 'This VideoCore video is archived and can no longer be played. Choose another one.',
    'unknown_state' => 'The state of this VideoCore video is not recognised. Run a sync on the Videos page and try again.',
    'processing' => 'This video is still being prepared. It will play as soon as it is ready.',
    'protected_public' => 'A protected video plays only on lesson pages. Public content (products, posts, the free lesson page) needs a separate public video.',
    'ensure' => [
        'no_origins' => 'No shop website is configured for VideoCore (VIDEOCORE_ORIGINS), so the video was not allowed on any website.',
        'ability_missing' => 'The VideoCore API key may not change videos, so the video was not allowed on the shop websites. Create a key with the videos:write ability.',
        'unavailable' => 'The content was saved, but it could not be checked whether the video is allowed on the shop websites. Save it again later.',
    ],
    'notice_title' => 'VideoCore video',
    'input' => [
        'invalid_type' => 'This video value is invalid. Enter a video URL or leave the field empty.',
    ],
];
