<?php

declare(strict_types=1);

/**
 * Connection page (namespace videocore::connection).
 */
return [
    'title' => 'VideoCore-Verbindung',
    'intro' => 'Diese Seite zeigt, ob der Shop für die Kommunikation mit VideoCore konfiguriert ist, und den aktuellen Zustand der Verbindung. Geheime Werte werden in der Serverumgebung festgelegt und hier nie angezeigt.',
    'setting' => 'Einstellung',
    'status' => 'Status',
    'configured' => 'konfiguriert',
    'missing' => 'fehlt',
    'settings' => [
        'url' => 'VideoCore-URL',
        'api_key' => 'API-Schlüssel',
        'embed_secret' => 'Geheimnis für signierte Einbettungen',
        'origins' => 'Shop-Origins',
    ],
    'embed_secret_hint' => 'Ohne Geheimnis für signierte Einbettungen bietet der Shop nur Schutzstufe 1 an.',
    'live_status' => 'Live-Status',
    'live' => [
        'check_again' => 'Erneut prüfen',
        'open_panel' => 'VideoCore-Panel öffnen',
        'request_id' => 'Anfrage-ID: :id',
        'http_error' => 'HTTP :status, Code :reason',
        'retry_after' => 'Versuchen Sie es in :seconds Sekunden erneut.',
        'messages' => [
            'connected' => 'Mit VideoCore verbunden.',
            'billing_inactive' => 'Verbunden, aber das VideoCore-Konto hat kein aktives Abonnement. Wiedergabe und Uploads werden abgelehnt, bis die Abrechnung wieder aktiv ist. Verwalten Sie die Abrechnung im VideoCore-Panel.',
            'not_configured' => 'Der Shop ist nicht verbunden: Die VideoCore-URL oder der API-Schlüssel ist nicht gesetzt. Setzen Sie VIDEOCORE_URL und VIDEOCORE_API_KEY in der Serverumgebung.',
            'key_invalid' => 'VideoCore akzeptiert den API-Schlüssel nicht. Prüfen Sie VIDEOCORE_API_KEY in der Serverumgebung.',
            'key_revoked' => 'Der API-Schlüssel wurde in VideoCore widerrufen. Erstellen Sie im VideoCore-Panel einen neuen Schlüssel und aktualisieren Sie VIDEOCORE_API_KEY.',
            'key_expired' => 'Der API-Schlüssel ist abgelaufen. Erstellen Sie im VideoCore-Panel einen neuen Schlüssel und aktualisieren Sie VIDEOCORE_API_KEY.',
            'account_suspended' => 'Das VideoCore-Konto ist gesperrt. Wenden Sie sich an den VideoCore-Support.',
            'key_owner_problem' => 'Der Benutzer, der diesen API-Schlüssel erstellt hat, ist gesperrt oder gehört nicht mehr zum Konto. Erstellen Sie einen neuen Schlüssel mit einem aktiven Benutzer.',
            'ability_missing' => 'Dem API-Schlüssel fehlt eine vom Shop benötigte Berechtigung. Erstellen Sie im VideoCore-Panel einen Schlüssel mit allen Berechtigungen.',
            'rate_limited' => 'VideoCore begrenzt vorübergehend die Anfragen dieses Shops.',
            'maintenance' => 'VideoCore befindet sich in Wartung. Versuchen Sie es später erneut.',
            'usage_unavailable' => 'VideoCore kann die Nutzungszahlen derzeit nicht lesen. Versuchen Sie es in einem Moment erneut.',
            'unreachable' => 'VideoCore ist nicht erreichbar. Prüfen Sie die URL und die Netzwerkverbindung des Servers und prüfen Sie dann erneut.',
            'unexpected_error' => 'VideoCore hat mit einem unerwarteten Fehler geantwortet. Falls er bestehen bleibt, nennen Sie dem VideoCore-Support die Anfrage-ID.',
        ],
        'labels' => [
            'account' => 'Konto',
            'api_key' => 'API-Schlüssel',
            'plan' => 'Tarif',
            'entitlement' => 'Abonnementstatus',
            'uploads' => 'Uploads',
            'period' => 'Abrechnungszeitraum',
        ],
        'no_plan' => 'keiner',
        'uploads_allowed' => 'erlaubt',
        'uploads_blocked' => 'nicht erlaubt',
    ],
];
