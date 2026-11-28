<?php

declare(strict_types=1);

/**
 * Library and video pages (namespace videocore::library).
 */
return [
    'title' => 'Videobibliothek',
    'list' => 'Videos',
    'untitled' => 'Video ohne Titel',
    'poster_alt' => 'Vorschaubild von :title',
    'sync_now' => 'Jetzt synchronisieren',
    'not_configured' => 'VideoCore ist noch nicht verbunden, daher gibt es keine Bibliothek, die angezeigt werden könnte.',
    'open_connection' => 'Seite „Verbindung“ öffnen',
    'showing_mirror' => 'Die folgende Liste stammt von der letzten Synchronisierung.',
    'deleted_still_used' => 'Gelöscht, aber noch verwendet',
    'columns' => [
        'poster' => 'Vorschaubild',
        'title' => 'Titel',
        'state' => 'Status',
        'length' => 'Länge',
        'size' => 'Größe',
        'protection' => 'Schutz',
        'used_in' => 'Verwendet in',
        'updated' => 'Aktualisiert',
    ],
    'protection' => [
        'protected' => 'Geschützt',
        'public' => 'Öffentlich',
    ],
    'filters' => [
        'all_states' => 'Alle Status',
        'unused' => 'Nirgends verwendet',
        'deleted' => 'Gelöschte Videos anzeigen',
    ],
    'broken' => [
        'title' => 'Inhalte verweisen auf Videos, die nicht abgespielt werden können',
        'intro' => 'Korrigieren Sie diese Seiten: Kunden und Besucher sehen einen leeren Player.',
        'missing' => 'das Video befindet sich nicht in Ihrer Bibliothek',
        'state' => 'das Video hat den Status :state',
    ],
    'used_in' => [
        'title' => 'Verwendet in',
        'none' => 'Nicht verwendet',
        'empty' => 'Keine Seite des Shops verwendet dieses Video.',
        'more' => 'und :count weitere',
        'type' => 'Typ',
        'content' => 'Inhalt',
        'locale' => 'Sprache',
        'audience' => 'Angezeigt für',
        'lesson' => 'Kunden, die die Lektion besitzen',
        'public' => 'Alle',
        'types' => [
            'webinar' => 'Webinar',
            'webinar_part' => 'Webinar-Teil',
            'webinar_part_element' => 'Webinar-Element',
            'post' => 'Beitrag',
            'product' => 'Produkt',
            'promo' => 'Kostenlose Lektionsseite',
        ],
    ],
];
