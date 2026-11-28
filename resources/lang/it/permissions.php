<?php

declare(strict_types=1);

/**
 * The `videocore:permissions` command (namespace videocore::permissions).
 */
return [
    'nothing' => 'Non mancava nulla: :permissions esistono e :grantees li hanno.',
    'created' => 'Permesso creato: :permission',
    'granted' => 'Assegnazioni aggiunte a :grantees: :count',
    'unheld' => 'Nessun ruolo ha :permissions (destinatari: :grantees). Assegnali nella schermata dei ruoli dell’amministrazione.',
    'missing' => 'Non installati dal driver :driver: :permissions. Definisci queste abilità nel negozio o scegli un altro videocore.permissions.driver.',
];
