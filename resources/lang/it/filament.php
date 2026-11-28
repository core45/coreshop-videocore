<?php

declare(strict_types=1);

/**
 * Filament plugin pages and the video field (namespace videocore::filament). Most texts are shared with the
 * Blade admin and live in the other files; only what exists in Filament alone is here.
 */
return [
    'navigation' => [
        'group' => 'Video',
        'upload' => 'Carica',
    ],
    'library' => [
        'deleted_hidden' => 'Senza i video eliminati',
        'deleted_included' => 'Con i video eliminati',
        'deleted_only' => 'Solo i video eliminati',
    ],
    'picker' => [
        'page' => 'Pagina',
        'video' => 'Video',
    ],
    'connection' => [
        'run_doctor' => 'Esegui la diagnostica',
        'doctor_heading' => 'Risultati della diagnostica',
    ],
];
