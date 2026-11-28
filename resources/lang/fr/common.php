<?php

declare(strict_types=1);

/**
 * Shared words: menu entries, entitlement and video state names, quota labels (namespace videocore::common).
 */
return [
    'menu' => [
        'videos' => 'Vidéos',
        'library' => 'Bibliothèque',
        'analytics' => 'Statistiques',
        'connection' => 'Connexion',
    ],
    'entitlement' => [
        'no_current_period' => 'Aucune période de facturation en cours.',
        'billing_inactive' => 'Aucun abonnement actif.',
        'payment_pending' => 'Quota de transfert épuisé ; en attente du paiement d\'un pack de transfert. Toute nouvelle lecture est refusée jusqu\'à son arrivée.',
        'capacity_restored' => 'Pack de transfert payé sur cette période.',
        'complimentary' => 'Forfait offert.',
        'active' => 'Abonnement actif.',
        'unknown' => 'État inconnu (:code).',
    ],
    'video_states' => [
        'uploading' => 'Envoi en cours',
        'validating' => 'Vérification',
        'queued' => 'En file d\'attente',
        'processing' => 'Traitement en cours',
        'ready' => 'Prête',
        'failed' => 'En échec',
        'archived' => 'Archivée',
        'deleted' => 'Supprimée',
        'unknown' => 'Inconnu',
    ],
    'quota' => [
        'labels' => [
            'storage' => 'Stockage',
            'transfer' => 'Transfert',
        ],
        'used_of' => ':used sur :limit',
        'percent' => ':percent %',
        'purchased' => 'dont :bytes achetés',
        'storage_split' => 'sources :source, fichiers générés :generated',
        'no_figures' => 'Aucun chiffre : le compte n\'a pas de période de facturation en cours.',
    ],
];
