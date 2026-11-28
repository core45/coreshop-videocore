<?php

declare(strict_types=1);

/**
 * Messages of the video attachment rules (namespace videocore::attachment).
 */
return [
    'unknown_video' => 'Este vídeo de VideoCore no está en la biblioteca. Ejecuta una sincronización en la página Vídeos e inténtalo de nuevo.',
    'deleted' => 'Este vídeo de VideoCore ha sido eliminado y ya no se puede usar.',
    'failed' => 'Este vídeo de VideoCore falló al procesarse y no se puede reproducir. Vuelve a procesarlo en VideoCore o elige otro.',
    'archived' => 'Este vídeo de VideoCore está archivado y ya no se puede reproducir. Elige otro.',
    'unknown_state' => 'No se reconoce el estado de este vídeo de VideoCore. Ejecuta una sincronización en la página Vídeos e inténtalo de nuevo.',
    'processing' => 'Este vídeo aún se está preparando. Se reproducirá en cuanto esté listo.',
    'protected_public' => 'Un vídeo protegido solo se reproduce en las páginas de lecciones. El contenido público (productos, entradas, la página de la lección gratuita) necesita un vídeo público aparte.',
    'ensure' => [
        'no_origins' => 'No hay ningún sitio web de la tienda configurado para VideoCore (VIDEOCORE_ORIGINS), por lo que el vídeo no se permitió en ningún sitio web.',
        'ability_missing' => 'La clave de API de VideoCore no puede modificar vídeos, por lo que el vídeo no se permitió en los sitios web de la tienda. Crea una clave con el permiso videos:write.',
        'unavailable' => 'El contenido se guardó, pero no se pudo comprobar si el vídeo está permitido en los sitios web de la tienda. Vuelve a guardarlo más tarde.',
    ],
    'notice_title' => 'Vídeo de VideoCore',
    'input' => [
        'invalid_type' => 'Este valor de vídeo no es válido. Introduce la URL de un vídeo o deja el campo vacío.',
    ],
];
