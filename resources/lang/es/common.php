<?php

declare(strict_types=1);

/**
 * Shared words: menu entries, entitlement and video state names, quota labels (namespace videocore::common).
 */
return [
    'menu' => [
        'videos' => 'Vídeos',
        'library' => 'Biblioteca',
        'analytics' => 'Analíticas',
        'connection' => 'Conexión',
    ],
    'entitlement' => [
        'no_current_period' => 'No hay un periodo de facturación en curso.',
        'billing_inactive' => 'No hay una suscripción activa.',
        'payment_pending' => 'Cuota de transferencia agotada; a la espera del pago de un paquete de transferencia. Se rechazan nuevas reproducciones hasta que se reciba.',
        'capacity_restored' => 'Paquete de transferencia pagado en este periodo.',
        'complimentary' => 'Plan de cortesía.',
        'active' => 'Suscripción activa.',
        'unknown' => 'Estado desconocido (:code).',
    ],
    'video_states' => [
        'uploading' => 'Subiendo',
        'validating' => 'Comprobando',
        'queued' => 'En cola',
        'processing' => 'Procesando',
        'ready' => 'Listo',
        'failed' => 'Fallido',
        'archived' => 'Archivado',
        'deleted' => 'Eliminado',
        'unknown' => 'Desconocido',
    ],
    'quota' => [
        'labels' => [
            'storage' => 'Almacenamiento',
            'transfer' => 'Transferencia',
        ],
        'used_of' => ':used de :limit',
        'percent' => ':percent %',
        'purchased' => 'incluidos :bytes comprados',
        'storage_split' => 'originales :source, archivos generados :generated',
        'no_figures' => 'Sin cifras: la cuenta no tiene un periodo de facturación en curso.',
    ],
];
