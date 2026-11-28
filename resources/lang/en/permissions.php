<?php

declare(strict_types=1);

/**
 * The `videocore:permissions` command (namespace videocore::permissions).
 */
return [
    'nothing' => 'Nothing was missing: :permissions exist and every role holding setting_access has them.',
    'created' => 'Permission created: :permission',
    'granted' => 'Grants added to roles holding :reference: :count',
    'unheld' => 'No role holds :permissions: no role holds :reference either. Grant them on the admin roles screen.',
];
