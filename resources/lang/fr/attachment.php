<?php

declare(strict_types=1);

/**
 * Messages of the video attachment rules (namespace videocore::attachment).
 */
return [
    'unknown_video' => 'Cette vidéo VideoCore n\'est pas dans la bibliothèque. Lancez une synchronisation sur la page Vidéos puis réessayez.',
    'deleted' => 'Cette vidéo VideoCore a été supprimée et ne peut plus être utilisée.',
    'failed' => 'Le traitement de cette vidéo VideoCore a échoué et elle ne peut pas être lue. Retraitez-la dans VideoCore ou choisissez-en une autre.',
    'archived' => 'Cette vidéo VideoCore est archivée et ne peut plus être lue. Choisissez-en une autre.',
    'unknown_state' => 'L\'état de cette vidéo VideoCore n\'est pas reconnu. Lancez une synchronisation sur la page Vidéos puis réessayez.',
    'processing' => 'Cette vidéo est encore en préparation. Elle sera lisible dès qu\'elle sera prête.',
    'protected_public' => 'Une vidéo protégée n\'est lue que sur les pages de leçon. Le contenu public (produits, articles, page de leçon gratuite) nécessite une vidéo publique distincte.',
    'ensure' => [
        'no_origins' => 'Aucun site de la boutique n\'est configuré pour VideoCore (VIDEOCORE_ORIGINS) ; la vidéo n\'a donc été autorisée sur aucun site.',
        'ability_missing' => 'La clé API VideoCore n\'a pas le droit de modifier les vidéos ; la vidéo n\'a donc pas été autorisée sur les sites de la boutique. Créez une clé avec la permission videos:write.',
        'unavailable' => 'Le contenu a été enregistré, mais il n\'a pas été possible de vérifier si la vidéo est autorisée sur les sites de la boutique. Enregistrez-le de nouveau plus tard.',
    ],
    'notice_title' => 'Vidéo VideoCore',
    'input' => [
        'invalid_type' => 'Cette valeur de vidéo n\'est pas valide. Saisissez l\'URL d\'une vidéo ou laissez le champ vide.',
    ],
];
