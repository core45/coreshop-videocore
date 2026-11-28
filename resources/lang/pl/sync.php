<?php

declare(strict_types=1);

/**
 * Sync command and sync status (namespace videocore::sync).
 */
return [
    'failure' => [
        'not_configured' => 'VideoCore nie jest skonfigurowany: ustaw adres URL i klucz API.',
        'key_refused' => 'VideoCore odrzucił klucz API (nieprawidłowy, unieważniony lub wygasły).',
        'account_suspended' => 'Konto VideoCore jest zawieszone albo zawieszono właściciela klucza.',
        'unreachable' => 'Nie można połączyć się z VideoCore.',
        'rate_limited' => 'VideoCore prosi o zwolnienie tempa lub trwają prace serwisowe; synchronizacja zostanie wznowiona przy następnym uruchomieniu.',
        'ability_missing' => 'Klucz API nie ma uprawnienia potrzebnego do synchronizacji (videos:read, account:read).',
        'api_error' => 'VideoCore odpowiedział nieoczekiwanym błędem.',
        'paging' => 'Pobieranie listy filmów z VideoCore utknęło w miejscu, dlatego synchronizację zatrzymano.',
        'state_missing' => 'Brakuje tabeli stanu synchronizacji: uruchom migracje pakietu.',
        'time_budget' => 'przekroczono limit czasu',
    ],
    'console' => [
        'video_and_full' => 'Użyj albo --full, albo --video, nie obu naraz.',
        'account_changed' => 'Konto VideoCore uległo zmianie: stara kopia została wyczyszczona i jest budowana od nowa.',
        'skipped' => 'Inna synchronizacja jest w toku; nic do zrobienia.',
        'completed' => 'Synchronizacja (:kind) zakończona.',
        'partial' => 'Synchronizacja zatrzymana wcześniej (:reason); zostanie wznowiona przy następnym uruchomieniu.',
        'retry_after' => 'VideoCore prosi o ponowienie za :seconds s.',
        'counts' => 'Strony :pages, nowe :created, zaktualizowane :updated, bez zmian :ignored, usunięte :tombstones.',
        'reconciliation' => 'Uzgadnianie: :candidates kandydatów, :deleted usuniętych, :cleared wyczyszczonych, :upserted odświeżonych, :deferred zostawionych na następny raz.',
        'polled' => 'Odświeżono filmy w trakcie przetwarzania: :count.',
    ],
    'flash' => [
        'queued' => 'Synchronizacja została dodana do kolejki.',
        'completed' => 'Lista filmów jest aktualna.',
        'skipped' => 'Inna synchronizacja jest już w toku.',
        'partial' => 'Synchronizacja zatrzymała się wcześniej i zostanie wznowiona w tle.',
    ],
    'status' => [
        'title' => 'Synchronizacja filmów',
        'never' => 'nigdy',
        'last_success' => 'Ostatnia udana synchronizacja',
        'last_full' => 'Ostatnie pełne uzgodnienie',
        'last_counts' => 'Ostatni przebieg',
        'counts_line' => ':created nowych, :updated zaktualizowanych, :tombstones usuniętych',
        'last_error' => 'Ostatni błąd',
        'sync_now' => 'Synchronizuj teraz',
    ],
];
