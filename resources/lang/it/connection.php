<?php

declare(strict_types=1);

/**
 * Connection page (namespace videocore::connection).
 */
return [
    'title' => 'Connessione a VideoCore',
    'intro' => 'Questa pagina mostra se il negozio è configurato per comunicare con VideoCore e lo stato attuale della connessione. I dati riservati sono impostati nell\'ambiente del server e non vengono mai mostrati qui.',
    'setting' => 'Impostazione',
    'status' => 'Stato',
    'configured' => 'configurato',
    'missing' => 'mancante',
    'settings' => [
        'url' => 'URL di VideoCore',
        'api_key' => 'Chiave API',
        'embed_secret' => 'Segreto di firma degli incorporamenti',
        'origins' => 'Origini del negozio',
    ],
    'embed_secret_hint' => 'Senza un segreto di firma degli incorporamenti il negozio offre solo il livello di protezione 1.',
    'live_status' => 'Stato attuale',
    'live' => [
        'check_again' => 'Controlla di nuovo',
        'open_panel' => 'Apri il pannello VideoCore',
        'request_id' => 'ID richiesta: :id',
        'http_error' => 'HTTP :status, codice :reason',
        'retry_after' => 'Riprova tra :seconds secondi.',
        'messages' => [
            'connected' => 'Connesso a VideoCore.',
            'billing_inactive' => 'Connesso, ma l\'account VideoCore non ha un abbonamento attivo. Riproduzione e caricamenti vengono rifiutati finché la fatturazione non torna attiva. Gestisci la fatturazione nel pannello VideoCore.',
            'not_configured' => 'Il negozio non è connesso: l\'URL di VideoCore o la chiave API non sono impostati. Imposta VIDEOCORE_URL e VIDEOCORE_API_KEY nell\'ambiente del server.',
            'key_invalid' => 'VideoCore non accetta la chiave API. Controlla VIDEOCORE_API_KEY nell\'ambiente del server.',
            'key_revoked' => 'La chiave API è stata revocata in VideoCore. Crea una nuova chiave nel pannello VideoCore e aggiorna VIDEOCORE_API_KEY.',
            'key_expired' => 'La chiave API è scaduta. Crea una nuova chiave nel pannello VideoCore e aggiorna VIDEOCORE_API_KEY.',
            'account_suspended' => 'L\'account VideoCore è sospeso. Contatta l\'assistenza di VideoCore.',
            'key_owner_problem' => 'L\'utente che ha creato questa chiave API è sospeso o non appartiene più all\'account. Crea una nuova chiave con un utente attivo.',
            'ability_missing' => 'Alla chiave API manca un permesso necessario al negozio. Crea una chiave con tutti i permessi nel pannello VideoCore.',
            'rate_limited' => 'VideoCore sta limitando per un momento le richieste di questo negozio.',
            'maintenance' => 'VideoCore è in manutenzione. Riprova più tardi.',
            'usage_unavailable' => 'VideoCore al momento non riesce a leggere i dati di utilizzo. Riprova tra poco.',
            'unreachable' => 'VideoCore non è raggiungibile. Controlla l\'URL e la connessione di rete del server, poi controlla di nuovo.',
            'unexpected_error' => 'VideoCore ha risposto con un errore imprevisto. Se persiste, comunica l\'ID richiesta all\'assistenza di VideoCore.',
        ],
        'labels' => [
            'account' => 'Account',
            'api_key' => 'Chiave API',
            'plan' => 'Piano',
            'entitlement' => 'Stato dell\'abbonamento',
            'uploads' => 'Caricamenti',
            'period' => 'Periodo di fatturazione',
        ],
        'no_plan' => 'nessuno',
        'uploads_allowed' => 'consentiti',
        'uploads_blocked' => 'non consentiti',
    ],
];
