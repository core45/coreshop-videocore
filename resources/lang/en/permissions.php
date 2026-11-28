<?php

declare(strict_types=1);

/**
 * The `videocore:permissions` command (namespace videocore::permissions).
 */
return [
    'nothing' => 'Nothing was missing: :permissions exist and :grantees have them.',
    'created' => 'Permission created: :permission',
    'granted' => 'Grants added to :grantees: :count',
    'unheld' => 'No role holds :permissions (grantees: :grantees). Grant them on the admin roles screen.',
    'missing' => 'Not installed by the :driver driver: :permissions. Define these abilities in the shop or choose another videocore.permissions.driver.',
];
