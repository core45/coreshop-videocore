<?php

declare(strict_types=1);

/**
 * The `videocore:permissions` command (namespace videocore::permissions).
 */
return [
    'nothing' => 'Rien ne manquait : :permissions existent et :grantees les possèdent.',
    'created' => 'Permission créée : :permission',
    'granted' => 'Attributions ajoutées à :grantees : :count',
    'unheld' => 'Aucun rôle ne possède :permissions (bénéficiaires : :grantees). Attribuez-les dans l’écran des rôles de l’administration.',
    'missing' => 'Non installées par le pilote :driver : :permissions. Définissez ces autorisations dans la boutique ou choisissez un autre videocore.permissions.driver.',
];
