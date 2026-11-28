<?php

declare(strict_types=1);

/**
 * Connection page (namespace videocore::connection).
 */
return [
    'title' => 'Conexión con VideoCore',
    'intro' => 'Esta página muestra si la tienda está configurada para comunicarse con VideoCore y el estado en directo de la conexión. Los secretos se definen en el entorno del servidor y nunca se muestran aquí.',
    'setting' => 'Ajuste',
    'status' => 'Estado',
    'configured' => 'configurado',
    'missing' => 'falta',
    'settings' => [
        'url' => 'URL de VideoCore',
        'api_key' => 'Clave de API',
        'embed_secret' => 'Secreto de firma de inserción',
        'origins' => 'Orígenes de la tienda',
    ],
    'embed_secret_hint' => 'Sin un secreto de firma de inserción, la tienda solo ofrece el nivel de protección 1.',
    'live_status' => 'Estado en directo',
    'live' => [
        'check_again' => 'Comprobar de nuevo',
        'open_panel' => 'Abrir el panel de VideoCore',
        'request_id' => 'ID de solicitud: :id',
        'http_error' => 'HTTP :status, código :reason',
        'retry_after' => 'Inténtalo de nuevo en :seconds segundos.',
        'messages' => [
            'connected' => 'Conectado con VideoCore.',
            'billing_inactive' => 'Conectado, pero la cuenta de VideoCore no tiene una suscripción activa. Se rechazan las reproducciones y las subidas hasta que la facturación vuelva a estar activa. Gestiona la facturación en el panel de VideoCore.',
            'not_configured' => 'La tienda no está conectada: no se ha definido la URL de VideoCore o la clave de API. Define VIDEOCORE_URL y VIDEOCORE_API_KEY en el entorno del servidor.',
            'key_invalid' => 'VideoCore no acepta la clave de API. Revisa VIDEOCORE_API_KEY en el entorno del servidor.',
            'key_revoked' => 'La clave de API fue revocada en VideoCore. Crea una clave nueva en el panel de VideoCore y actualiza VIDEOCORE_API_KEY.',
            'key_expired' => 'La clave de API ha caducado. Crea una clave nueva en el panel de VideoCore y actualiza VIDEOCORE_API_KEY.',
            'account_suspended' => 'La cuenta de VideoCore está suspendida. Contacta con el soporte de VideoCore.',
            'key_owner_problem' => 'El usuario que creó esta clave de API está suspendido o ya no pertenece a la cuenta. Crea una clave nueva con un usuario activo.',
            'ability_missing' => 'A la clave de API le falta un permiso que necesita la tienda. Crea una clave con todos los permisos en el panel de VideoCore.',
            'rate_limited' => 'VideoCore está limitando por un momento las solicitudes de esta tienda.',
            'maintenance' => 'VideoCore está en mantenimiento. Inténtalo de nuevo más tarde.',
            'usage_unavailable' => 'VideoCore no puede leer las cifras de uso ahora mismo. Inténtalo de nuevo en un momento.',
            'unreachable' => 'No se puede contactar con VideoCore. Revisa la URL y la conexión de red del servidor y vuelve a comprobar.',
            'unexpected_error' => 'VideoCore respondió con un error inesperado. Si persiste, indica el ID de solicitud al soporte de VideoCore.',
        ],
        'labels' => [
            'account' => 'Cuenta',
            'api_key' => 'Clave de API',
            'plan' => 'Plan',
            'entitlement' => 'Estado de la suscripción',
            'uploads' => 'Subidas',
            'period' => 'Periodo de facturación',
        ],
        'no_plan' => 'ninguno',
        'uploads_allowed' => 'permitidas',
        'uploads_blocked' => 'no permitidas',
    ],
];
