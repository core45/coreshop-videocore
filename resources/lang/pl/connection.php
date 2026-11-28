<?php

declare(strict_types=1);

/**
 * Connection page (namespace videocore::connection).
 */
return [
    'title' => 'Połączenie z VideoCore',
    'intro' => 'Ta strona pokazuje, czy sklep jest skonfigurowany do pracy z VideoCore, oraz aktualny stan połączenia. Sekrety ustawia się w środowisku serwera i nigdy nie są tu wyświetlane.',
    'setting' => 'Ustawienie',
    'status' => 'Stan',
    'configured' => 'skonfigurowane',
    'missing' => 'brak',
    'settings' => [
        'url' => 'Adres VideoCore',
        'api_key' => 'Klucz API',
        'embed_secret' => 'Sekret podpisu osadzeń',
        'origins' => 'Adresy (origin) sklepu',
    ],
    'embed_secret_hint' => 'Bez sekretu podpisu osadzeń sklep oferuje wyłącznie poziom ochrony 1.',
    'live_status' => 'Stan na żywo',
    'live' => [
        'check_again' => 'Sprawdź ponownie',
        'open_panel' => 'Otwórz panel VideoCore',
        'request_id' => 'Identyfikator żądania: :id',
        'http_error' => 'HTTP :status, kod :reason',
        'retry_after' => 'Spróbuj ponownie za :seconds s.',
        'messages' => [
            'connected' => 'Połączono z VideoCore.',
            'billing_inactive' => 'Połączono, ale konto VideoCore nie ma aktywnej subskrypcji. Odtwarzanie i wgrywanie są wstrzymane, dopóki rozliczenia nie zostaną wznowione. Rozliczeniami zarządza się w panelu VideoCore.',
            'not_configured' => 'Sklep nie jest połączony: brak adresu VideoCore lub klucza API. Ustaw VIDEOCORE_URL i VIDEOCORE_API_KEY w środowisku serwera.',
            'key_invalid' => 'VideoCore nie akceptuje klucza API. Sprawdź VIDEOCORE_API_KEY w środowisku serwera.',
            'key_revoked' => 'Klucz API został unieważniony w VideoCore. Utwórz nowy klucz w panelu VideoCore i zaktualizuj VIDEOCORE_API_KEY.',
            'key_expired' => 'Klucz API wygasł. Utwórz nowy klucz w panelu VideoCore i zaktualizuj VIDEOCORE_API_KEY.',
            'account_suspended' => 'Konto VideoCore jest zawieszone. Skontaktuj się z pomocą techniczną VideoCore.',
            'key_owner_problem' => 'Użytkownik, który utworzył ten klucz API, jest zawieszony lub nie należy już do konta. Utwórz nowy klucz na koncie aktywnego użytkownika.',
            'ability_missing' => 'Klucz API nie ma uprawnienia potrzebnego sklepowi. Utwórz w panelu VideoCore klucz ze wszystkimi uprawnieniami.',
            'rate_limited' => 'VideoCore na chwilę ogranicza liczbę żądań z tego sklepu.',
            'maintenance' => 'VideoCore jest w trakcie prac serwisowych. Spróbuj ponownie później.',
            'usage_unavailable' => 'VideoCore nie może teraz odczytać danych o zużyciu. Spróbuj ponownie za chwilę.',
            'unreachable' => 'Nie można połączyć się z VideoCore. Sprawdź adres i połączenie sieciowe serwera, a potem sprawdź ponownie.',
            'unexpected_error' => 'VideoCore odpowiedział nieoczekiwanym błędem. Jeśli problem się powtarza, podaj identyfikator żądania pomocy technicznej VideoCore.',
        ],
        'labels' => [
            'account' => 'Konto',
            'api_key' => 'Klucz API',
            'plan' => 'Plan',
            'entitlement' => 'Stan subskrypcji',
            'uploads' => 'Wgrywanie plików',
            'period' => 'Okres rozliczeniowy',
        ],
        'no_plan' => 'brak',
        'uploads_allowed' => 'dozwolone',
        'uploads_blocked' => 'niedozwolone',
    ],
];
