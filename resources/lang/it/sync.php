<?php

declare(strict_types=1);

/**
 * Sync command and sync status (namespace videocore::sync).
 */
return [
    'failure' => [
        'not_configured' => 'VideoCore non è configurato: imposta l\'URL e la chiave API.',
        'key_refused' => 'VideoCore ha rifiutato la chiave API (non valida, revocata o scaduta).',
        'account_suspended' => 'L\'account VideoCore o il proprietario della chiave è sospeso.',
        'unreachable' => 'VideoCore non è raggiungibile.',
        'rate_limited' => 'VideoCore ci ha chiesto di rallentare oppure è in manutenzione; la sincronizzazione riprenderà la prossima volta.',
        'ability_missing' => 'Alla chiave API manca un permesso necessario alla sincronizzazione (videos:read, account:read).',
        'api_error' => 'VideoCore ha risposto con un errore imprevisto.',
        'paging' => 'L\'elenco dei video di VideoCore non ha fatto progressi, quindi la sincronizzazione è stata interrotta.',
        'state_missing' => 'Manca la tabella di stato della sincronizzazione: esegui le migrazioni del pacchetto.',
        'time_budget' => 'il tempo a disposizione è esaurito',
    ],
    'console' => [
        'video_and_full' => 'Usa --full oppure --video, non entrambi.',
        'account_changed' => 'L\'account VideoCore è cambiato: la vecchia copia è stata cancellata e viene ricostruita.',
        'skipped' => 'È in corso un\'altra sincronizzazione; nulla da fare.',
        'completed' => 'Sincronizzazione (:kind) completata.',
        'partial' => 'Sincronizzazione interrotta prima del termine (:reason); riprenderà la prossima volta.',
        'retry_after' => 'VideoCore chiede di riprovare tra :seconds secondi.',
        'counts' => 'Pagine :pages, creati :created, aggiornati :updated, invariati :ignored, eliminati :tombstones.',
        'reconciliation' => 'Riconciliazione: :candidates candidati, :deleted eliminati, :cleared rimossi, :upserted aggiornati, :deferred rimandati alla prossima esecuzione.',
        'polled' => 'Aggiornati :count video in elaborazione.',
    ],
    'flash' => [
        'queued' => 'La sincronizzazione è stata messa in coda.',
        'completed' => 'L\'elenco dei video è aggiornato.',
        'skipped' => 'È già in corso un\'altra sincronizzazione.',
        'partial' => 'La sincronizzazione si è interrotta prima del termine e riprenderà in background.',
    ],
    'status' => [
        'title' => 'Sincronizzazione dei video',
        'never' => 'mai',
        'last_success' => 'Ultima sincronizzazione riuscita',
        'last_full' => 'Ultima riconciliazione completa',
        'last_counts' => 'Ultima esecuzione',
        'counts_line' => ':created nuovi, :updated aggiornati, :tombstones eliminati',
        'last_error' => 'Ultimo errore',
        'sync_now' => 'Sincronizza ora',
    ],
];
