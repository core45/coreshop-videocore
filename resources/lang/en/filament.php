<?php

declare(strict_types=1);

/**
 * Filament plugin pages and the video field (namespace videocore::filament). Most texts are shared with the
 * Blade admin and live in the other files; only what exists in Filament alone is here.
 */
return [
    'navigation' => [
        'group' => 'Videos',
        'upload' => 'Upload',
    ],
    'library' => [
        'deleted_hidden' => 'Without deleted videos',
        'deleted_included' => 'With deleted videos',
        'deleted_only' => 'Deleted videos only',
    ],
    'picker' => [
        'page' => 'Page',
        'video' => 'Video',
    ],
    'connection' => [
        'run_doctor' => 'Run the doctor',
        'doctor_heading' => 'Doctor checks',
    ],
];
