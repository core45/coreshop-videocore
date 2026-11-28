<?php

declare(strict_types=1);

/**
 * Shared words: menu entries, entitlement and video state names, quota labels (namespace videocore::common).
 */
return [
    'menu' => [
        'videos' => 'Videos',
        'library' => 'Bibliothek',
        'analytics' => 'Analysen',
        'connection' => 'Verbindung',
    ],
    'entitlement' => [
        'no_current_period' => 'Kein aktueller Abrechnungszeitraum.',
        'billing_inactive' => 'Kein aktives Abonnement.',
        'payment_pending' => 'Transfervolumen aufgebraucht; es wird auf die Zahlung eines Transferpakets gewartet. Neue Wiedergaben werden abgelehnt, bis die Zahlung eingegangen ist.',
        'capacity_restored' => 'Transferpaket in diesem Zeitraum bezahlt.',
        'complimentary' => 'Kostenloser Tarif.',
        'active' => 'Aktives Abonnement.',
        'unknown' => 'Unbekannter Status (:code).',
    ],
    'video_states' => [
        'uploading' => 'Wird hochgeladen',
        'validating' => 'Wird geprüft',
        'queued' => 'In der Warteschlange',
        'processing' => 'Wird verarbeitet',
        'ready' => 'Bereit',
        'failed' => 'Fehlgeschlagen',
        'archived' => 'Archiviert',
        'deleted' => 'Gelöscht',
        'unknown' => 'Unbekannt',
    ],
    'quota' => [
        'labels' => [
            'storage' => 'Speicher',
            'transfer' => 'Transfer',
        ],
        'used_of' => ':used von :limit',
        'percent' => ':percent %',
        'purchased' => 'einschließlich :bytes zugekauft',
        'storage_split' => 'Quelldateien :source, erzeugte Dateien :generated',
        'no_figures' => 'Keine Zahlen: Das Konto hat keinen aktuellen Abrechnungszeitraum.',
    ],
];
