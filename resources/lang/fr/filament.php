<?php

declare(strict_types=1);

/**
 * Filament plugin pages and the video field (namespace videocore::filament). Most texts are shared with the
 * Blade admin and live in the other files; only what exists in Filament alone is here.
 */
return [
    'navigation' => [
        'group' => 'Vidéos',
        'upload' => 'Téléverser',
    ],
    'library' => [
        'deleted_hidden' => 'Sans les vidéos supprimées',
        'deleted_included' => 'Avec les vidéos supprimées',
        'deleted_only' => 'Vidéos supprimées uniquement',
    ],
    'picker' => [
        'page' => 'Page',
        'video' => 'Vidéo',
    ],
    'connection' => [
        'run_doctor' => 'Lancer le diagnostic',
        'doctor_heading' => 'Résultats du diagnostic',
    ],
];
