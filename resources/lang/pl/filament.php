<?php

declare(strict_types=1);

/**
 * Filament plugin pages and the video field (namespace videocore::filament). Most texts are shared with the
 * Blade admin and live in the other files; only what exists in Filament alone is here.
 */
return [
    'navigation' => [
        'group' => 'Filmy',
        'upload' => 'Prześlij',
    ],
    'library' => [
        'deleted_hidden' => 'Bez usuniętych filmów',
        'deleted_included' => 'Z usuniętymi filmami',
        'deleted_only' => 'Tylko usunięte filmy',
    ],
    'picker' => [
        'page' => 'Strona',
        'video' => 'Film',
    ],
    'connection' => [
        'run_doctor' => 'Uruchom diagnostykę',
        'doctor_heading' => 'Wyniki diagnostyki',
    ],
];
