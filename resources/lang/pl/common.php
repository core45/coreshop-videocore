<?php

declare(strict_types=1);

/**
 * Shared words: menu entries, entitlement and video state names, quota labels (namespace videocore::common).
 */
return [
    'menu' => [
        'videos' => 'Wideo',
        'library' => 'Biblioteka',
        'analytics' => 'Statystyki',
        'connection' => 'Połączenie',
    ],
    'entitlement' => [
        'no_current_period' => 'Brak bieżącego okresu rozliczeniowego.',
        'billing_inactive' => 'Brak aktywnej subskrypcji.',
        'payment_pending' => 'Limit transferu wyczerpany; oczekiwanie na płatność za pakiet transferu. Nowe odtwarzanie jest wstrzymane do czasu zaksięgowania płatności.',
        'capacity_restored' => 'Pakiet transferu opłacony w tym okresie.',
        'complimentary' => 'Plan bezpłatny (przyznany ręcznie).',
        'active' => 'Aktywna subskrypcja.',
        'unknown' => 'Nieznany stan (:code).',
    ],
    'video_states' => [
        'uploading' => 'Wysyłanie',
        'validating' => 'Sprawdzanie',
        'queued' => 'W kolejce',
        'processing' => 'Przetwarzanie',
        'ready' => 'Gotowy',
        'failed' => 'Błąd',
        'archived' => 'Zarchiwizowany',
        'deleted' => 'Usunięty',
        'unknown' => 'Nieznany',
    ],
    'quota' => [
        'labels' => [
            'storage' => 'Przestrzeń dyskowa',
            'transfer' => 'Transfer',
        ],
        'used_of' => ':used z :limit',
        'percent' => ':percent %',
        'purchased' => 'w tym :bytes dokupione',
        'storage_split' => 'pliki źródłowe :source, pliki wygenerowane :generated',
        'no_figures' => 'Brak danych: konto nie ma bieżącego okresu rozliczeniowego.',
    ],
];
