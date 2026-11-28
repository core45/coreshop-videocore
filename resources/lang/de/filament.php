<?php

declare(strict_types=1);

/**
 * Filament plugin pages and the video field (namespace videocore::filament). Most texts are shared with the
 * Blade admin and live in the other files; only what exists in Filament alone is here.
 */
return [
    'navigation' => [
        'group' => 'Videos',
        'upload' => 'Hochladen',
    ],
    'library' => [
        'deleted_hidden' => 'Ohne gelöschte Videos',
        'deleted_included' => 'Mit gelöschten Videos',
        'deleted_only' => 'Nur gelöschte Videos',
    ],
    'picker' => [
        'page' => 'Seite',
        'video' => 'Video',
    ],
    'connection' => [
        'run_doctor' => 'Diagnose ausführen',
        'doctor_heading' => 'Diagnoseergebnisse',
    ],
];
