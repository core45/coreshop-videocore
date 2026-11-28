<?php

declare(strict_types=1);

/**
 * Connection page (namespace videocore::connection).
 */
return [
    'title' => 'Connexion VideoCore',
    'intro' => 'Cette page indique si la boutique est configurée pour communiquer avec VideoCore, ainsi que l\'état en direct de la connexion. Les secrets sont définis dans l\'environnement du serveur et ne sont jamais affichés ici.',
    'setting' => 'Paramètre',
    'status' => 'Statut',
    'configured' => 'configuré',
    'missing' => 'manquant',
    'settings' => [
        'url' => 'URL de VideoCore',
        'api_key' => 'Clé API',
        'embed_secret' => 'Secret de signature des intégrations',
        'origins' => 'Origines de la boutique',
    ],
    'embed_secret_hint' => 'Sans secret de signature des intégrations, la boutique ne propose que le niveau de protection 1.',
    'live_status' => 'État en direct',
    'live' => [
        'check_again' => 'Vérifier à nouveau',
        'open_panel' => 'Ouvrir le panneau VideoCore',
        'request_id' => 'ID de requête : :id',
        'http_error' => 'HTTP :status, code :reason',
        'retry_after' => 'Réessayez dans :seconds secondes.',
        'messages' => [
            'connected' => 'Connecté à VideoCore.',
            'billing_inactive' => 'Connecté, mais le compte VideoCore n\'a aucun abonnement actif. La lecture et les envois sont refusés tant que la facturation n\'est pas réactivée. Gérez la facturation dans le panneau VideoCore.',
            'not_configured' => 'La boutique n\'est pas connectée : l\'URL de VideoCore ou la clé API n\'est pas définie. Renseignez VIDEOCORE_URL et VIDEOCORE_API_KEY dans l\'environnement du serveur.',
            'key_invalid' => 'VideoCore n\'accepte pas la clé API. Vérifiez VIDEOCORE_API_KEY dans l\'environnement du serveur.',
            'key_revoked' => 'La clé API a été révoquée dans VideoCore. Créez une nouvelle clé dans le panneau VideoCore et mettez à jour VIDEOCORE_API_KEY.',
            'key_expired' => 'La clé API a expiré. Créez une nouvelle clé dans le panneau VideoCore et mettez à jour VIDEOCORE_API_KEY.',
            'account_suspended' => 'Le compte VideoCore est suspendu. Contactez le support VideoCore.',
            'key_owner_problem' => 'L\'utilisateur qui a créé cette clé API est suspendu ou n\'appartient plus au compte. Créez une nouvelle clé avec un utilisateur actif.',
            'ability_missing' => 'La clé API n\'a pas une permission dont la boutique a besoin. Créez une clé avec toutes les permissions dans le panneau VideoCore.',
            'rate_limited' => 'VideoCore limite momentanément les requêtes de cette boutique.',
            'maintenance' => 'VideoCore est en maintenance. Réessayez plus tard.',
            'usage_unavailable' => 'VideoCore ne peut pas lire les chiffres d\'utilisation pour le moment. Réessayez dans un instant.',
            'unreachable' => 'VideoCore est injoignable. Vérifiez l\'URL et la connexion réseau du serveur, puis vérifiez à nouveau.',
            'unexpected_error' => 'VideoCore a répondu par une erreur inattendue. Si le problème persiste, communiquez l\'ID de requête au support VideoCore.',
        ],
        'labels' => [
            'account' => 'Compte',
            'api_key' => 'Clé API',
            'plan' => 'Forfait',
            'entitlement' => 'État de l\'abonnement',
            'uploads' => 'Envois',
            'period' => 'Période de facturation',
        ],
        'no_plan' => 'aucun',
        'uploads_allowed' => 'autorisés',
        'uploads_blocked' => 'non autorisés',
    ],
];
