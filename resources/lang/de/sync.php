<?php

declare(strict_types=1);

/**
 * Sync command and sync status (namespace videocore::sync).
 */
return [
    'failure' => [
        'not_configured' => 'VideoCore ist nicht konfiguriert: Legen Sie die URL und den API-Schlüssel fest.',
        'key_refused' => 'VideoCore hat den API-Schlüssel abgelehnt (ungültig, widerrufen oder abgelaufen).',
        'account_suspended' => 'Das VideoCore-Konto oder der Schlüsselinhaber ist gesperrt.',
        'unreachable' => 'VideoCore ist nicht erreichbar.',
        'rate_limited' => 'VideoCore hat darum gebeten, langsamer zu arbeiten, oder befindet sich in Wartung; die Synchronisierung wird beim nächsten Mal fortgesetzt.',
        'ability_missing' => 'Dem API-Schlüssel fehlt eine für die Synchronisierung benötigte Berechtigung (videos:read, account:read).',
        'api_error' => 'VideoCore hat mit einem unerwarteten Fehler geantwortet.',
        'paging' => 'Die VideoCore-Videoliste hat keinen Fortschritt gemacht, daher wurde die Synchronisierung beendet.',
        'state_missing' => 'Die Tabelle für den Synchronisierungsstatus fehlt: Führen Sie die Migrationen des Pakets aus.',
        'time_budget' => 'das Zeitbudget ist aufgebraucht',
    ],
    'console' => [
        'video_and_full' => 'Verwenden Sie entweder --full oder --video, nicht beides.',
        'account_changed' => 'Das VideoCore-Konto hat sich geändert: Die alte Kopie wurde geleert und wird neu aufgebaut.',
        'skipped' => 'Eine andere Synchronisierung läuft bereits; nichts zu tun.',
        'completed' => 'Synchronisierung (:kind) abgeschlossen.',
        'partial' => 'Synchronisierung vorzeitig beendet (:reason); sie wird beim nächsten Mal fortgesetzt.',
        'retry_after' => 'VideoCore bittet darum, es in :seconds Sekunden erneut zu versuchen.',
        'counts' => 'Seiten :pages, erstellt :created, aktualisiert :updated, unverändert :ignored, gelöscht :tombstones.',
        'reconciliation' => 'Abgleich: :candidates Kandidaten, :deleted gelöscht, :cleared entfernt, :upserted aktualisiert, :deferred für den nächsten Lauf zurückgestellt.',
        'polled' => 'In Bearbeitung befindliche Videos aktualisiert: :count.',
    ],
    'flash' => [
        'queued' => 'Die Synchronisierung wurde in die Warteschlange gestellt.',
        'completed' => 'Die Videoliste ist auf dem neuesten Stand.',
        'skipped' => 'Eine andere Synchronisierung läuft bereits.',
        'partial' => 'Die Synchronisierung wurde vorzeitig beendet und wird im Hintergrund fortgesetzt.',
    ],
    'status' => [
        'title' => 'Video-Synchronisierung',
        'never' => 'nie',
        'last_success' => 'Letzte erfolgreiche Synchronisierung',
        'last_full' => 'Letzter vollständiger Abgleich',
        'last_counts' => 'Letzter Lauf',
        'counts_line' => ':created neu, :updated aktualisiert, :tombstones gelöscht',
        'last_error' => 'Letzter Fehler',
        'sync_now' => 'Jetzt synchronisieren',
    ],
];
