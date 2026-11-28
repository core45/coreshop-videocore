<?php

declare(strict_types=1);

/**
 * The `videocore:permissions` command (namespace videocore::permissions).
 */
return [
    'nothing' => 'Nichts fehlte: :permissions existieren und :grantees haben sie.',
    'created' => 'Berechtigung erstellt: :permission',
    'granted' => 'Zuweisungen an :grantees hinzugefügt: :count',
    'unheld' => 'Keine Rolle hat :permissions (Empfänger: :grantees). Weise sie in der Rollenverwaltung zu.',
    'missing' => 'Vom Treiber :driver nicht installiert: :permissions. Definiere diese Fähigkeiten im Shop oder wähle einen anderen videocore.permissions.driver.',
];
