<?php

declare(strict_types=1);

/**
 * Polecenie `videocore:adopt` (przestrzeń nazw videocore::adopt).
 */
return [
    'mode' => [
        'report' => 'Tylko raport: nic w treści ani w VideoCore nie zostanie zmienione.',
        'changes' => 'Zlecono zmiany: stosowane są tylko podane opcje.',
    ],
    'cannot_run' => [
        'not_configured' => 'VideoCore nie jest skonfigurowany: ustaw VIDEOCORE_URL i VIDEOCORE_API_KEY.',
        'unreachable' => 'Nie można połączyć się z VideoCore. Nic nie zmieniono; spróbuj później.',
        'api_error' => 'VideoCore odrzucił żądanie: :message',
        'sync_failed' => 'Synchronizacja przed skanowaniem nie powiodła się: :reason',
        'sync_partial' => 'Synchronizacja zatrzymała się wcześniej, więc biblioteka jest niepełna. Uruchom polecenie ponownie za kilka minut.',
    ],
    'sync' => [
        'done' => 'Biblioteka zsynchronizowana.',
        'skipped' => 'Trwa inna synchronizacja; używam biblioteki w obecnym stanie.',
    ],
    'references' => [
        'title' => 'Filmy używane w treściach sklepu: :videos',
    ],
    'classification' => [
        'title' => 'Filmy według stanu',
    ],
    'bucket' => [
        'ready' => 'gotowy',
        'not_ready' => 'jeszcze niegotowy (wysyłanie lub przetwarzanie)',
        'failed' => 'błąd przetwarzania',
        'archived' => 'zarchiwizowany',
        'deleted' => 'usunięty',
        'unknown' => 'nieznany temu kontu (inne konto lub błędny identyfikator)',
    ],
    'audience' => [
        'lesson' => 'lekcja',
        'public' => 'publiczna',
    ],
    'both_contexts' => [
        'title' => 'Filmy używane w lekcjach i na stronach publicznych (nie można ich chronić, dopóki nie zostaną rozdzielone): :count',
    ],
    'protected_public' => [
        'title' => 'BŁĄD: chronione filmy na stronach publicznych (odwiedzający nie mogą ich odtworzyć): :count',
    ],
    'unknown_videos' => [
        'title' => 'BŁĄD: filmy nieznane temu kontu (inne konto, usunięte konto albo błędny identyfikator): :count',
    ],
    'foreign_host' => [
        'title' => 'BŁĄD: linki osadzenia VideoCore na innym hoście niż VIDEOCORE_URL: :count',
    ],
    'invalid_embed' => [
        'title' => 'BŁĄD: linki na hoście VideoCore, które nie są poprawnym adresem osadzenia: :count',
    ],
    'other_videos' => [
        'title' => 'Adresy Vimeo i YouTube nadal w użyciu (informacja do migracji, bez zmian): :count',
    ],
    'non_canonical' => [
        'title' => 'Adresy VideoCore w niekanonicznej postaci: :count',
    ],
    'missing_rules' => [
        'title' => 'Filmy bez reguły osadzania dla adresu sklepu: :count',
    ],
    'reason' => [
        'escaped_ampersand' => 'zakodowany znak &',
        'signature_parameters' => 'parametry vc_',
        'other' => 'dodatkowe parametry lub inna postać',
    ],
    'fix_urls' => [
        'hint' => 'Uruchom ponownie z --fix-urls, aby przepisać te adresy.',
        'done' => 'Przepisane adresy: :fixed, bez zmian: :skipped, błędy: :failed.',
        'promo' => 'Adres strony darmowej lekcji to wartość konfiguracji: zmień go tam.',
    ],
    'rules' => [
        'hint' => 'Uruchom ponownie z --add-rules, aby dodać brakujące reguły.',
        'done' => 'Dodane reguły: :added, już istniały: :present, odrzucone: :refused.',
    ],
    'next' => [
        'title' => 'Co dalej',
        'nothing' => 'Nic nie wymaga uwagi.',
        'errors' => 'Napraw filmy, które nie mogą się odtworzyć: zastąp adres filmem w stanie „gotowy” albo przywróć usunięty film.',
        'foreign_host' => 'Zastąp linki z innego hosta filmami tego konta (z hosta VIDEOCORE_URL) albo popraw VIDEOCORE_URL, jeśli jest błędny. Pakiet ich nie sprawdza ani nie poprawia.',
        'invalid_embed' => 'Popraw ręcznie linki na hoście VideoCore, które nie są poprawnym adresem osadzenia (port, dane logowania, wielkie litery w identyfikatorze, końcowy ukośnik, dodatkowa ścieżka): użyj kodu osadzenia z biblioteki. Pakiet ich nie sprawdza ani nie poprawia.',
        'split' => 'Daj lekcjom i stronom publicznym osobne filmy, zanim zabezpieczysz wspólny.',
        'fix_urls' => 'Uruchom z --fix-urls, aby uporządkować zapisane adresy.',
        'add_rules' => 'Uruchom z --add-rules, aby zezwolić na strony sklepu przy tych filmach.',
        'migrate' => 'Wgraj filmy z Vimeo i YouTube do VideoCore, gdy będziesz gotowy na przeniesienie.',
    ],
    'report' => [
        'exists' => 'Plik :path już istnieje. Użyj --force, aby go nadpisać.',
        'directory' => 'Nie można zapisać :path: folder nie istnieje lub nie jest zapisywalny.',
        'written' => 'Raport zapisany w :path.',
        'failed' => 'Nie udało się zapisać raportu w :path.',
    ],
];
