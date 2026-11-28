<?php

declare(strict_types=1);

/**
 * Filament plugin pages and the video field (namespace videocore::filament). Most texts are shared with the
 * Blade admin and live in the other files; only what exists in Filament alone is here.
 */
return [
    'navigation' => [
        'group' => 'Vídeos',
        'upload' => 'Subir',
    ],
    'library' => [
        'deleted_hidden' => 'Sin vídeos eliminados',
        'deleted_included' => 'Con vídeos eliminados',
        'deleted_only' => 'Solo vídeos eliminados',
    ],
    'picker' => [
        'page' => 'Página',
        'video' => 'Vídeo',
    ],
    'connection' => [
        'run_doctor' => 'Ejecutar el diagnóstico',
        'doctor_heading' => 'Resultados del diagnóstico',
    ],
];
