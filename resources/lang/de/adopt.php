<?php

declare(strict_types=1);

/**
 * The `videocore:adopt` command (namespace videocore::adopt).
 */
return [
    'mode' => [
        'report' => 'Nur Bericht: Weder die Inhalte noch VideoCore werden verändert.',
        'changes' => 'Änderungen wurden angefordert: Es werden nur die angegebenen Optionen angewendet.',
    ],
    'cannot_run' => [
        'not_configured' => 'VideoCore ist nicht konfiguriert: Setzen Sie VIDEOCORE_URL und VIDEOCORE_API_KEY.',
        'unreachable' => 'VideoCore ist nicht erreichbar. Es wurde nichts geändert; versuchen Sie es später erneut.',
        'api_error' => 'VideoCore hat die Anfrage abgelehnt: :message',
        'sync_failed' => 'Die Synchronisierung vor dem Scan ist fehlgeschlagen: :reason',
        'sync_partial' => 'Die Synchronisierung wurde vorzeitig beendet, daher ist die Bibliothek unvollständig. Führen Sie den Befehl in einigen Minuten erneut aus.',
    ],
    'sync' => [
        'done' => 'Bibliothek synchronisiert.',
        'skipped' => 'Eine andere Synchronisierung läuft bereits; die Bibliothek wird unverändert verwendet.',
    ],
    'references' => [
        'title' => 'Von den Shop-Inhalten verwendete Videos: :videos',
    ],
    'classification' => [
        'title' => 'Videos nach Status',
    ],
    'bucket' => [
        'ready' => 'bereit',
        'not_ready' => 'noch nicht bereit (wird hochgeladen oder verarbeitet)',
        'failed' => 'fehlgeschlagen',
        'archived' => 'archiviert',
        'deleted' => 'gelöscht',
        'unknown' => 'diesem Konto unbekannt (anderes Konto oder falsch eingegebene ID)',
    ],
    'audience' => [
        'lesson' => 'Lektion',
        'public' => 'öffentlich',
    ],
    'both_contexts' => [
        'title' => 'Videos, die in Lektionen und auf öffentlichen Seiten verwendet werden (können erst nach der Trennung geschützt werden): :count',
    ],
    'protected_public' => [
        'title' => 'FEHLER: Geschützte Videos auf öffentlichen Seiten (Besucher können sie nicht abspielen): :count',
    ],
    'unknown_videos' => [
        'title' => 'FEHLER: Videos, die diesem Konto unbekannt sind (anderes Konto, gelöschtes Konto oder falsch eingegebene ID): :count',
    ],
    'foreign_host' => [
        'title' => 'FEHLER: VideoCore-Einbettungslinks auf einem anderen Host als VIDEOCORE_URL: :count',
    ],
    'invalid_embed' => [
        'title' => 'FEHLER: Links auf dem VideoCore-Host, die keine gültige Einbettungsadresse sind: :count',
    ],
    'other_videos' => [
        'title' => 'Noch verwendete Vimeo- und YouTube-URLs (Hinweis für eine Migration, werden nicht verändert): :count',
    ],
    'non_canonical' => [
        'title' => 'VideoCore-URLs, die nicht in kanonischer Form vorliegen: :count',
    ],
    'missing_rules' => [
        'title' => 'Videos, denen eine Einbettungsregel für eine Shop-Origin fehlt: :count',
    ],
    'reason' => [
        'escaped_ampersand' => 'maskiertes Kaufmanns-Und',
        'signature_parameters' => 'vc_-Parameter',
        'other' => 'zusätzliche Parameter oder andere Form',
    ],
    'fix_urls' => [
        'hint' => 'Führen Sie den Befehl erneut mit --fix-urls aus, um diese URLs umzuschreiben.',
        'done' => 'URLs umgeschrieben: :fixed, unverändert belassen: :skipped, fehlgeschlagen: :failed.',
        'promo' => 'Die URL der kostenlosen Lektionsseite ist ein Konfigurationswert: Ändern Sie sie dort.',
    ],
    'rules' => [
        'hint' => 'Führen Sie den Befehl erneut mit --add-rules aus, um die fehlenden Regeln hinzuzufügen.',
        'done' => 'Regeln hinzugefügt: :added, bereits vorhanden: :present, abgelehnt: :refused.',
    ],
    'next' => [
        'title' => 'Nächste Schritte',
        'nothing' => 'Nichts erfordert Aufmerksamkeit.',
        'errors' => 'Beheben Sie die Videos, die nicht abgespielt werden können: Ersetzen Sie die URL durch ein bereites Video oder stellen Sie das Video wieder her.',
        'foreign_host' => 'Ersetzen Sie die Links auf einem anderen Host durch Videos dieses Kontos (auf dem Host von VIDEOCORE_URL) oder korrigieren Sie VIDEOCORE_URL, falls sie falsch ist. Das Paket prüft oder verändert sie nie.',
        'invalid_embed' => 'Korrigieren Sie die Links auf dem VideoCore-Host, die keine gültige Einbettungsadresse sind (ein Port, Zugangsdaten, Großbuchstaben in der ID, ein abschließender Schrägstrich, ein zusätzlicher Pfad), von Hand: Verwenden Sie den Einbettungscode aus der Bibliothek. Das Paket prüft oder verändert sie nie.',
        'split' => 'Geben Sie Lektionen und öffentlichen Seiten jeweils ein eigenes Video, bevor Sie ein gemeinsam genutztes Video schützen.',
        'fix_urls' => 'Führen Sie den Befehl mit --fix-urls aus, um die gespeicherten URLs zu bereinigen.',
        'add_rules' => 'Führen Sie den Befehl mit --add-rules aus, um die Shop-Websites für diese Videos zuzulassen.',
        'migrate' => 'Laden Sie die Vimeo- und YouTube-Videos zu VideoCore hoch, sobald Sie sie umziehen möchten.',
    ],
    'report' => [
        'exists' => 'Die Datei :path existiert bereits. Verwenden Sie --force, um sie zu überschreiben.',
        'directory' => ':path kann nicht geschrieben werden: Der Ordner existiert nicht oder ist nicht beschreibbar.',
        'written' => 'Bericht nach :path geschrieben.',
        'failed' => 'Der Bericht konnte nicht nach :path geschrieben werden.',
    ],
];
