<?php

declare(strict_types=1);

/**
 * Library and video pages (namespace videocore::library).
 */
return [
    'title' => 'Biblioteka filmów',
    'list' => 'Filmy',
    'untitled' => 'Film bez tytułu',
    'poster_alt' => 'Miniatura: :title',
    'sync_now' => 'Synchronizuj teraz',
    'not_configured' => 'VideoCore nie jest jeszcze połączony, więc nie ma biblioteki do pokazania.',
    'open_connection' => 'Otwórz stronę Połączenie',
    'showing_mirror' => 'Poniższa lista pochodzi z ostatniej synchronizacji.',
    'deleted_still_used' => 'Usunięte, nadal używane',
    'columns' => [
        'poster' => 'Miniatura',
        'title' => 'Tytuł',
        'state' => 'Stan',
        'length' => 'Długość',
        'size' => 'Rozmiar',
        'protection' => 'Ochrona',
        'used_in' => 'Użyte w',
        'updated' => 'Zmieniono',
    ],
    'protection' => [
        'protected' => 'Chronione',
        'public' => 'Publiczne',
    ],
    'filters' => [
        'all_states' => 'Wszystkie stany',
        'unused' => 'Nigdzie nieużywane',
        'deleted' => 'Pokaż usunięte filmy',
    ],
    'broken' => [
        'title' => 'Treści wskazują filmy, które nie mogą się odtworzyć',
        'intro' => 'Popraw te strony: klienci i odwiedzający widzą pusty odtwarzacz.',
        'missing' => 'filmu nie ma w Twojej bibliotece',
        'state' => 'film ma stan: :state',
    ],
    'used_in' => [
        'title' => 'Użyte w',
        'none' => 'Nieużywane',
        'empty' => 'Żadna strona sklepu nie używa tego filmu.',
        'more' => 'i :count więcej',
        'type' => 'Rodzaj',
        'content' => 'Treść',
        'locale' => 'Język',
        'audience' => 'Widoczne dla',
        'lesson' => 'Klientów, którzy mają tę lekcję',
        'public' => 'Wszystkich',
        'types' => [
            'webinar' => 'Webinar',
            'webinar_part' => 'Część webinaru',
            'webinar_part_element' => 'Element webinaru',
            'post' => 'Wpis',
            'product' => 'Produkt',
            'promo' => 'Strona darmowej lekcji',
        ],
    ],
];
