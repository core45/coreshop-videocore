<?php

declare(strict_types=1);

/**
 * Messages of the video attachment rules (namespace videocore::attachment).
 */
return [
    'unknown_video' => 'Questo video VideoCore non è nella libreria. Esegui una sincronizzazione nella pagina Video e riprova.',
    'deleted' => 'Questo video VideoCore è stato eliminato e non può più essere usato.',
    'failed' => 'L\'elaborazione di questo video VideoCore non è riuscita e il video non può essere riprodotto. Rielaboralo in VideoCore oppure scegline un altro.',
    'archived' => 'Questo video VideoCore è archiviato e non può più essere riprodotto. Scegline un altro.',
    'unknown_state' => 'Lo stato di questo video VideoCore non è riconosciuto. Esegui una sincronizzazione nella pagina Video e riprova.',
    'processing' => 'Questo video è ancora in preparazione. Verrà riprodotto non appena sarà pronto.',
    'protected_public' => 'Un video protetto viene riprodotto solo nelle pagine delle lezioni. I contenuti pubblici (prodotti, articoli, la pagina della lezione gratuita) richiedono un video pubblico separato.',
    'ensure' => [
        'no_origins' => 'Nessun sito web del negozio è configurato per VideoCore (VIDEOCORE_ORIGINS), quindi il video non è stato consentito su nessun sito.',
        'ability_missing' => 'La chiave API di VideoCore non può modificare i video, quindi il video non è stato consentito sui siti web del negozio. Crea una chiave con il permesso videos:write.',
        'unavailable' => 'Il contenuto è stato salvato, ma non è stato possibile verificare se il video è consentito sui siti web del negozio. Salvalo di nuovo più tardi.',
    ],
    'notice_title' => 'Video VideoCore',
    'input' => [
        'invalid_type' => 'Questo valore video non è valido. Inserisci l\'URL di un video oppure lascia il campo vuoto.',
    ],
];
