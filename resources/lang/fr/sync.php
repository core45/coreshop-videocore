<?php

declare(strict_types=1);

/**
 * Sync command and sync status (namespace videocore::sync).
 */
return [
    'failure' => [
        'not_configured' => 'VideoCore n\'est pas configuré : renseignez l\'URL et la clé API.',
        'key_refused' => 'VideoCore a refusé la clé API (invalide, révoquée ou expirée).',
        'account_suspended' => 'Le compte VideoCore ou le propriétaire de la clé est suspendu.',
        'unreachable' => 'VideoCore est injoignable.',
        'rate_limited' => 'VideoCore nous a demandé de ralentir ou est en maintenance ; la synchronisation reprendra la prochaine fois.',
        'ability_missing' => 'La clé API n\'a pas une permission nécessaire à la synchronisation (videos:read, account:read).',
        'api_error' => 'VideoCore a répondu par une erreur inattendue.',
        'paging' => 'La liste des vidéos de VideoCore n\'a pas progressé ; la synchronisation a donc été arrêtée.',
        'state_missing' => 'La table d\'état de synchronisation est absente : exécutez les migrations du package.',
        'time_budget' => 'le temps imparti est écoulé',
    ],
    'console' => [
        'video_and_full' => 'Utilisez soit --full, soit --video, pas les deux.',
        'account_changed' => 'Le compte VideoCore a changé : l\'ancien miroir a été vidé et est en cours de reconstruction.',
        'skipped' => 'Une autre synchronisation est en cours ; rien à faire.',
        'completed' => 'Synchronisation (:kind) terminée.',
        'partial' => 'Synchronisation arrêtée prématurément (:reason) ; elle reprendra la prochaine fois.',
        'retry_after' => 'VideoCore demande de réessayer dans :seconds secondes.',
        'counts' => 'Pages :pages, créées :created, mises à jour :updated, inchangées :ignored, supprimées :tombstones.',
        'reconciliation' => 'Réconciliation : :candidates candidates, :deleted supprimées, :cleared retirées, :upserted actualisées, :deferred laissées pour la prochaine exécution.',
        'polled' => 'Actualisation de :count vidéos en cours de traitement.',
    ],
    'flash' => [
        'queued' => 'La synchronisation a été mise en file d\'attente.',
        'completed' => 'La liste des vidéos est à jour.',
        'skipped' => 'Une autre synchronisation est déjà en cours.',
        'partial' => 'La synchronisation s\'est arrêtée prématurément et reprendra en arrière-plan.',
    ],
    'status' => [
        'title' => 'Synchronisation des vidéos',
        'never' => 'jamais',
        'last_success' => 'Dernière synchronisation réussie',
        'last_full' => 'Dernière réconciliation complète',
        'last_counts' => 'Dernière exécution',
        'counts_line' => ':created nouvelles, :updated mises à jour, :tombstones supprimées',
        'last_error' => 'Dernière erreur',
        'sync_now' => 'Synchroniser maintenant',
    ],
];
