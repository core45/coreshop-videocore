<?php

declare(strict_types=1);

/**
 * Komunikaty reguł dołączania filmu (przestrzeń nazw videocore::attachment).
 */
return [
    'unknown_video' => 'Tego filmu VideoCore nie ma w bibliotece. Uruchom synchronizację w bibliotece i spróbuj ponownie.',
    'deleted' => 'Ten film VideoCore został usunięty i nie można go już używać.',
    'failed' => 'Przetwarzanie tego filmu VideoCore nie powiodło się i nie można go odtworzyć. Przetwórz go ponownie w VideoCore lub wybierz inny.',
    'archived' => 'Ten film VideoCore jest zarchiwizowany i nie można go już odtworzyć. Wybierz inny.',
    'unknown_state' => 'Stan tego filmu VideoCore nie jest rozpoznany. Uruchom synchronizację w bibliotece i spróbuj ponownie.',
    'processing' => 'Ten film jest jeszcze przygotowywany. Będzie można go odtworzyć, gdy tylko będzie gotowy.',
    'protected_public' => 'Chroniony film odtwarza się tylko na stronach lekcji. Treści publiczne (produkty, wpisy, strona darmowej lekcji) wymagają osobnego, publicznego filmu.',
    'ensure' => [
        'no_origins' => 'Dla VideoCore nie skonfigurowano żadnej strony sklepu (VIDEOCORE_ORIGINS), więc film nie został dopuszczony na żadnej stronie.',
        'ability_missing' => 'Klucz API VideoCore nie może zmieniać filmów, więc film nie został dopuszczony na stronach sklepu. Utwórz klucz z uprawnieniem videos:write.',
        'unavailable' => 'Treść zapisano, ale nie udało się sprawdzić, czy film jest dopuszczony na stronach sklepu. Zapisz ją ponownie później.',
    ],
    'notice_title' => 'Film VideoCore',
    'input' => [
        'invalid_type' => 'Wartość w polu filmu jest nieprawidłowa. Wpisz adres URL filmu lub zostaw pole puste.',
    ],
];
