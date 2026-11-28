<?php

declare(strict_types=1);

/**
 * Library and video pages (namespace videocore::library).
 */
return [
    'title' => 'Bibliothèque vidéo',
    'list' => 'Vidéos',
    'untitled' => 'Vidéo sans titre',
    'poster_alt' => 'Affiche de :title',
    'sync_now' => 'Synchroniser maintenant',
    'not_configured' => 'VideoCore n\'est pas encore connecté ; il n\'y a donc pas de bibliothèque à afficher.',
    'open_connection' => 'Ouvrir la page Connexion',
    'showing_mirror' => 'La liste ci-dessous provient de la dernière synchronisation.',
    'deleted_still_used' => 'Supprimée, encore utilisée',
    'columns' => [
        'poster' => 'Affiche',
        'title' => 'Titre',
        'state' => 'État',
        'length' => 'Durée',
        'size' => 'Taille',
        'protection' => 'Protection',
        'used_in' => 'Utilisée dans',
        'updated' => 'Mise à jour',
    ],
    'protection' => [
        'protected' => 'Protégée',
        'public' => 'Publique',
    ],
    'filters' => [
        'all_states' => 'Tous les états',
        'unused' => 'Utilisée nulle part',
        'deleted' => 'Afficher les vidéos supprimées',
    ],
    'broken' => [
        'title' => 'Du contenu pointe vers des vidéos qui ne peuvent pas être lues',
        'intro' => 'Corrigez ces pages : les clients et les visiteurs voient un lecteur vide.',
        'missing' => 'la vidéo n\'est pas dans votre bibliothèque',
        'state' => 'la vidéo est :state',
    ],
    'used_in' => [
        'title' => 'Utilisée dans',
        'none' => 'Non utilisée',
        'empty' => 'Aucune page de la boutique n\'utilise cette vidéo.',
        'more' => 'et :count de plus',
        'type' => 'Type',
        'content' => 'Contenu',
        'locale' => 'Langue',
        'audience' => 'Visible par',
        'lesson' => 'Les clients qui possèdent la leçon',
        'public' => 'Tout le monde',
        'types' => [
            'webinar' => 'Webinaire',
            'webinar_part' => 'Partie de webinaire',
            'webinar_part_element' => 'Élément de webinaire',
            'post' => 'Article',
            'product' => 'Produit',
            'promo' => 'Page de leçon gratuite',
        ],
    ],
];
