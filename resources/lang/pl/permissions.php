<?php

declare(strict_types=1);

/**
 * The `videocore:permissions` command (namespace videocore::permissions).
 */
return [
    'nothing' => 'Niczego nie brakowało: :permissions istnieją i mają je :grantees.',
    'created' => 'Utworzono uprawnienie: :permission',
    'granted' => 'Nadane (:grantees): :count',
    'unheld' => 'Żadna rola nie ma :permissions (odbiorcy: :grantees). Nadaj je na ekranie ról w panelu administracyjnym.',
    'missing' => 'Sterownik :driver nie zainstalował: :permissions. Zdefiniuj te uprawnienia w sklepie albo wybierz inny videocore.permissions.driver.',
];
