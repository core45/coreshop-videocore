<?php

declare(strict_types=1);

/**
 * The `videocore:adopt` command (namespace videocore::adopt).
 */
return [
    'mode' => [
        'report' => 'Rapport seul : rien n\'est modifié dans le contenu ni chez VideoCore.',
        'changes' => 'Des modifications ont été demandées : seules les options indiquées sont appliquées.',
    ],
    'cannot_run' => [
        'not_configured' => 'VideoCore n\'est pas configuré : renseignez VIDEOCORE_URL et VIDEOCORE_API_KEY.',
        'unreachable' => 'VideoCore est injoignable. Rien n\'a été modifié ; réessayez plus tard.',
        'api_error' => 'VideoCore a refusé la requête : :message',
        'sync_failed' => 'La synchronisation précédant l\'analyse a échoué : :reason',
        'sync_partial' => 'La synchronisation s\'est arrêtée prématurément, la bibliothèque est donc incomplète. Relancez la commande dans quelques minutes.',
    ],
    'sync' => [
        'done' => 'Bibliothèque synchronisée.',
        'skipped' => 'Une autre synchronisation est en cours ; la bibliothèque est utilisée telle quelle.',
    ],
    'references' => [
        'title' => 'Vidéos utilisées par le contenu de la boutique : :videos',
    ],
    'classification' => [
        'title' => 'Vidéos par état',
    ],
    'bucket' => [
        'ready' => 'prête',
        'not_ready' => 'pas encore prête (envoi ou traitement en cours)',
        'failed' => 'en échec',
        'archived' => 'archivée',
        'deleted' => 'supprimée',
        'unknown' => 'inconnue de ce compte (autre compte ou identifiant mal saisi)',
    ],
    'audience' => [
        'lesson' => 'leçon',
        'public' => 'public',
    ],
    'both_contexts' => [
        'title' => 'Vidéos utilisées dans des leçons et sur des pages publiques (impossibles à protéger tant qu\'elles ne sont pas séparées) : :count',
    ],
    'protected_public' => [
        'title' => 'ERREUR : vidéos protégées sur des pages publiques (les visiteurs ne peuvent pas les lire) : :count',
    ],
    'unknown_videos' => [
        'title' => 'ERREUR : vidéos inconnues de ce compte (autre compte, compte supprimé ou identifiant mal saisi) : :count',
    ],
    'foreign_host' => [
        'title' => 'ERREUR : liens d\'intégration VideoCore sur un autre hôte que VIDEOCORE_URL : :count',
    ],
    'invalid_embed' => [
        'title' => 'ERREUR : liens sur l\'hôte VideoCore qui ne sont pas une adresse d\'intégration valide : :count',
    ],
    'other_videos' => [
        'title' => 'URL Vimeo et YouTube encore utilisées (information pour une migration, rien n\'est modifié) : :count',
    ],
    'non_canonical' => [
        'title' => 'URL VideoCore qui ne sont pas sous forme canonique : :count',
    ],
    'missing_rules' => [
        'title' => 'Vidéos sans règle d\'intégration pour une origine de la boutique : :count',
    ],
    'reason' => [
        'escaped_ampersand' => 'esperluette échappée',
        'signature_parameters' => 'paramètres vc_',
        'other' => 'paramètres supplémentaires ou forme différente',
    ],
    'fix_urls' => [
        'hint' => 'Relancez avec --fix-urls pour réécrire ces URL.',
        'done' => 'URL réécrites : :fixed, laissées en l\'état : :skipped, en échec : :failed.',
        'promo' => 'L\'URL de la page de leçon gratuite est une valeur de configuration : modifiez-la à cet endroit.',
    ],
    'rules' => [
        'hint' => 'Relancez avec --add-rules pour ajouter les règles manquantes.',
        'done' => 'Règles ajoutées : :added, déjà présentes : :present, refusées : :refused.',
    ],
    'next' => [
        'title' => 'Que faire ensuite',
        'nothing' => 'Rien ne demande votre attention.',
        'errors' => 'Corrigez les vidéos qui ne peuvent pas être lues : remplacez l\'URL par une vidéo prête, ou restaurez la vidéo.',
        'foreign_host' => 'Remplacez les liens vers un autre hôte par des vidéos de ce compte (sur l\'hôte VIDEOCORE_URL), ou corrigez VIDEOCORE_URL s\'il est erroné. Le package ne les vérifie ni ne les réécrit jamais.',
        'invalid_embed' => 'Corrigez à la main les liens sur l\'hôte VideoCore qui ne sont pas une adresse d\'intégration valide (port, identifiants de connexion, majuscules dans l\'identifiant, barre oblique finale, chemin supplémentaire) : utilisez le code d\'intégration de la bibliothèque. Le package ne les vérifie ni ne les réécrit jamais.',
        'split' => 'Donnez aux leçons et aux pages publiques leur propre vidéo avant de protéger une vidéo partagée.',
        'fix_urls' => 'Lancez avec --fix-urls pour nettoyer les URL enregistrées.',
        'add_rules' => 'Lancez avec --add-rules pour autoriser les sites de la boutique sur ces vidéos.',
        'migrate' => 'Importez les vidéos Vimeo et YouTube dans VideoCore quand vous serez prêt à les migrer.',
    ],
    'report' => [
        'exists' => 'Le fichier :path existe déjà. Utilisez --force pour l\'écraser.',
        'directory' => 'Impossible d\'écrire :path : le dossier n\'existe pas ou n\'est pas accessible en écriture.',
        'written' => 'Rapport écrit dans :path.',
        'failed' => 'Impossible d\'écrire le rapport dans :path.',
    ],
];
