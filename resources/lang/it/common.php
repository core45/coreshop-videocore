<?php

declare(strict_types=1);

/**
 * Shared words: menu entries, entitlement and video state names, quota labels (namespace videocore::common).
 */
return [
    'menu' => [
        'videos' => 'Video',
        'library' => 'Libreria',
        'analytics' => 'Analytics',
        'connection' => 'Connessione',
    ],
    'entitlement' => [
        'no_current_period' => 'Nessun periodo di fatturazione in corso.',
        'billing_inactive' => 'Nessun abbonamento attivo.',
        'payment_pending' => 'Traffico incluso esaurito; in attesa del pagamento di un pacchetto di trasferimento. La nuova riproduzione viene rifiutata finché non arriva.',
        'capacity_restored' => 'Pacchetto di trasferimento pagato in questo periodo.',
        'complimentary' => 'Piano omaggio.',
        'active' => 'Abbonamento attivo.',
        'unknown' => 'Stato sconosciuto (:code).',
    ],
    'video_states' => [
        'uploading' => 'Caricamento',
        'validating' => 'Verifica',
        'queued' => 'In coda',
        'processing' => 'Elaborazione',
        'ready' => 'Pronto',
        'failed' => 'Fallito',
        'archived' => 'Archiviato',
        'deleted' => 'Eliminato',
        'unknown' => 'Sconosciuto',
    ],
    'quota' => [
        'labels' => [
            'storage' => 'Spazio di archiviazione',
            'transfer' => 'Trasferimento',
        ],
        'used_of' => ':used di :limit',
        'percent' => ':percent %',
        'purchased' => 'inclusi :bytes acquistati',
        'storage_split' => 'sorgenti :source, file generati :generated',
        'no_figures' => 'Nessun dato: l\'account non ha un periodo di fatturazione in corso.',
    ],
];
