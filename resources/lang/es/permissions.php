<?php

declare(strict_types=1);

/**
 * The `videocore:permissions` command (namespace videocore::permissions).
 */
return [
    'nothing' => 'No faltaba nada: :permissions existen y :grantees los tienen.',
    'created' => 'Permiso creado: :permission',
    'granted' => 'Asignaciones añadidas a :grantees: :count',
    'unheld' => 'Ningún rol tiene :permissions (destinatarios: :grantees). Asígnalos en la pantalla de roles del administrador.',
    'missing' => 'El controlador :driver no instaló: :permissions. Define estas capacidades en la tienda o elige otro videocore.permissions.driver.',
];
