<?php

declare(strict_types=1);

/**
 * Library and video pages (namespace videocore::library).
 */
return [
    'title' => 'Libreria video',
    'list' => 'Video',
    'untitled' => 'Video senza titolo',
    'poster_alt' => 'Copertina di :title',
    'sync_now' => 'Sincronizza ora',
    'not_configured' => 'VideoCore non è ancora connesso, quindi non c\'è nessuna libreria da mostrare.',
    'open_connection' => 'Apri la pagina Connessione',
    'showing_mirror' => 'L\'elenco qui sotto proviene dall\'ultima sincronizzazione.',
    'deleted_still_used' => 'Eliminato, ancora in uso',
    'columns' => [
        'poster' => 'Copertina',
        'title' => 'Titolo',
        'state' => 'Stato',
        'length' => 'Durata',
        'size' => 'Dimensione',
        'protection' => 'Protezione',
        'used_in' => 'Usato in',
        'updated' => 'Aggiornato',
    ],
    'protection' => [
        'protected' => 'Protetto',
        'public' => 'Pubblico',
    ],
    'filters' => [
        'all_states' => 'Tutti gli stati',
        'unused' => 'Non usati da nessuna parte',
        'deleted' => 'Mostra i video eliminati',
    ],
    'broken' => [
        'title' => 'Contenuti che puntano a video non riproducibili',
        'intro' => 'Correggi queste pagine: clienti e visitatori vedono un lettore vuoto.',
        'missing' => 'il video non è nella tua libreria',
        'state' => 'il video è :state',
    ],
    'used_in' => [
        'title' => 'Usato in',
        'none' => 'Non usato',
        'empty' => 'Nessuna pagina del negozio usa questo video.',
        'more' => 'e altri :count',
        'type' => 'Tipo',
        'content' => 'Contenuto',
        'locale' => 'Lingua',
        'audience' => 'Mostrato a',
        'lesson' => 'Clienti che possiedono la lezione',
        'public' => 'Tutti',
        'types' => [
            'webinar' => 'Webinar',
            'webinar_part' => 'Parte di webinar',
            'webinar_part_element' => 'Elemento di webinar',
            'post' => 'Articolo',
            'product' => 'Prodotto',
            'promo' => 'Pagina della lezione gratuita',
        ],
    ],
];
