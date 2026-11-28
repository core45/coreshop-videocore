<?php

declare(strict_types=1);

/**
 * The `videocore:adopt` command (namespace videocore::adopt).
 */
return [
    'mode' => [
        'report' => 'Solo rapporto: nulla viene modificato nei contenuti o in VideoCore.',
        'changes' => 'Sono state richieste modifiche: vengono applicate solo le opzioni indicate.',
    ],
    'cannot_run' => [
        'not_configured' => 'VideoCore non è configurato: imposta VIDEOCORE_URL e VIDEOCORE_API_KEY.',
        'unreachable' => 'VideoCore non è raggiungibile. Non è stato modificato nulla; riprova più tardi.',
        'api_error' => 'VideoCore ha rifiutato la richiesta: :message',
        'sync_failed' => 'La sincronizzazione prima della scansione non è riuscita: :reason',
        'sync_partial' => 'La sincronizzazione si è interrotta prima del termine, quindi la libreria è incompleta. Esegui di nuovo il comando tra qualche minuto.',
    ],
    'sync' => [
        'done' => 'Libreria sincronizzata.',
        'skipped' => 'È in corso un\'altra sincronizzazione; viene usata la libreria così com\'è.',
    ],
    'references' => [
        'title' => 'Video usati nei contenuti del negozio: :videos',
    ],
    'classification' => [
        'title' => 'Video per stato',
    ],
    'bucket' => [
        'ready' => 'pronti',
        'not_ready' => 'non ancora pronti (in caricamento o in elaborazione)',
        'failed' => 'falliti',
        'archived' => 'archiviati',
        'deleted' => 'eliminati',
        'unknown' => 'sconosciuti a questo account (un altro account o un ID errato)',
    ],
    'audience' => [
        'lesson' => 'lezione',
        'public' => 'pubblico',
    ],
    'both_contexts' => [
        'title' => 'Video usati nelle lezioni e nelle pagine pubbliche (non possono essere protetti finché non vengono separati): :count',
    ],
    'protected_public' => [
        'title' => 'ERRORE: video protetti nelle pagine pubbliche (i visitatori non possono riprodurli): :count',
    ],
    'unknown_videos' => [
        'title' => 'ERRORE: video sconosciuti a questo account (un altro account, un account eliminato o un ID errato): :count',
    ],
    'foreign_host' => [
        'title' => 'ERRORE: link di incorporamento VideoCore su un host diverso da VIDEOCORE_URL: :count',
    ],
    'invalid_embed' => [
        'title' => 'ERRORE: link sull\'host VideoCore che non sono un indirizzo di incorporamento valido: :count',
    ],
    'other_videos' => [
        'title' => 'URL di Vimeo e YouTube ancora in uso (informazione per una migrazione, non vengono toccati): :count',
    ],
    'non_canonical' => [
        'title' => 'URL VideoCore non in forma canonica: :count',
    ],
    'missing_rules' => [
        'title' => 'Video senza una regola di incorporamento per un\'origine del negozio: :count',
    ],
    'reason' => [
        'escaped_ampersand' => 'e commerciale con escape',
        'signature_parameters' => 'parametri vc_',
        'other' => 'parametri aggiuntivi o forma diversa',
    ],
    'fix_urls' => [
        'hint' => 'Esegui di nuovo con --fix-urls per riscrivere questi URL.',
        'done' => 'URL riscritti: :fixed, lasciati invariati: :skipped, falliti: :failed.',
        'promo' => 'L\'URL della pagina della lezione gratuita è un valore di configurazione: modificalo lì.',
    ],
    'rules' => [
        'hint' => 'Esegui di nuovo con --add-rules per aggiungere le regole mancanti.',
        'done' => 'Regole aggiunte: :added, già presenti: :present, rifiutate: :refused.',
    ],
    'next' => [
        'title' => 'Cosa fare ora',
        'nothing' => 'Nulla richiede attenzione.',
        'errors' => 'Correggi i video che non possono essere riprodotti: sostituisci l\'URL con un video pronto oppure ripristina il video.',
        'foreign_host' => 'Sostituisci i link su un altro host con video di questo account (sull\'host VIDEOCORE_URL), oppure correggi VIDEOCORE_URL se è errato. Il pacchetto non li controlla né li riscrive mai.',
        'invalid_embed' => 'Correggi a mano i link sull\'host VideoCore che non sono un indirizzo di incorporamento valido (una porta, credenziali di accesso, lettere maiuscole nell\'ID, una barra finale, un percorso aggiuntivo): usa il codice di incorporamento dalla libreria. Il pacchetto non li controlla né li riscrive mai.',
        'split' => 'Assegna a lezioni e pagine pubbliche un video distinto prima di proteggere un video condiviso.',
        'fix_urls' => 'Esegui con --fix-urls per ripulire gli URL salvati.',
        'add_rules' => 'Esegui con --add-rules per consentire i siti web del negozio su questi video.',
        'migrate' => 'Carica su VideoCore i video di Vimeo e YouTube quando sei pronto a spostarli.',
    ],
    'report' => [
        'exists' => 'Il file :path esiste già. Usa --force per sovrascriverlo.',
        'directory' => 'Impossibile scrivere :path: la cartella non esiste o non è scrivibile.',
        'written' => 'Rapporto scritto in :path.',
        'failed' => 'Impossibile scrivere il rapporto in :path.',
    ],
];
