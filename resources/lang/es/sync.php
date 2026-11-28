<?php

declare(strict_types=1);

/**
 * Sync command and sync status (namespace videocore::sync).
 */
return [
    'failure' => [
        'not_configured' => 'VideoCore no está configurado: define la URL y la clave de API.',
        'key_refused' => 'VideoCore rechazó la clave de API (no válida, revocada o caducada).',
        'account_suspended' => 'La cuenta de VideoCore o el propietario de la clave está suspendido.',
        'unreachable' => 'No se pudo contactar con VideoCore.',
        'rate_limited' => 'VideoCore nos pidió reducir el ritmo o está en mantenimiento; la sincronización se reanudará la próxima vez.',
        'ability_missing' => 'A la clave de API le falta un permiso que necesita la sincronización (videos:read, account:read).',
        'api_error' => 'VideoCore respondió con un error inesperado.',
        'paging' => 'El listado de vídeos de VideoCore no avanzó, por lo que se detuvo la sincronización.',
        'state_missing' => 'Falta la tabla de estado de la sincronización: ejecuta las migraciones del paquete.',
        'time_budget' => 'se agotó el tiempo disponible',
    ],
    'console' => [
        'video_and_full' => 'Usa --full o --video, no ambos.',
        'account_changed' => 'La cuenta de VideoCore cambió: se borró la copia anterior y se está reconstruyendo.',
        'skipped' => 'Hay otra sincronización en curso; no hay nada que hacer.',
        'completed' => 'Sincronización (:kind) completada.',
        'partial' => 'La sincronización se detuvo antes de tiempo (:reason); se reanudará la próxima vez.',
        'retry_after' => 'VideoCore pide reintentar en :seconds segundos.',
        'counts' => 'Páginas :pages, creados :created, actualizados :updated, sin cambios :ignored, eliminados :tombstones.',
        'reconciliation' => 'Conciliación: :candidates candidatos, :deleted eliminados, :cleared retirados, :upserted actualizados, :deferred pendientes para la próxima ejecución.',
        'polled' => 'Se actualizaron :count vídeos en curso.',
    ],
    'flash' => [
        'queued' => 'La sincronización se puso en cola.',
        'completed' => 'La lista de vídeos está al día.',
        'skipped' => 'Ya hay otra sincronización en curso.',
        'partial' => 'La sincronización se detuvo antes de tiempo y se reanudará en segundo plano.',
    ],
    'status' => [
        'title' => 'Sincronización de vídeos',
        'never' => 'nunca',
        'last_success' => 'Última sincronización correcta',
        'last_full' => 'Última conciliación completa',
        'last_counts' => 'Última ejecución',
        'counts_line' => ':created nuevos, :updated actualizados, :tombstones eliminados',
        'last_error' => 'Último error',
        'sync_now' => 'Sincronizar ahora',
    ],
];
