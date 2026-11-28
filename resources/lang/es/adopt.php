<?php

declare(strict_types=1);

/**
 * The `videocore:adopt` command (namespace videocore::adopt).
 */
return [
    'mode' => [
        'report' => 'Solo informe: no se cambia nada en el contenido ni en VideoCore.',
        'changes' => 'Se solicitaron cambios: solo se aplican las opciones indicadas.',
    ],
    'cannot_run' => [
        'not_configured' => 'VideoCore no está configurado: define VIDEOCORE_URL y VIDEOCORE_API_KEY.',
        'unreachable' => 'No se pudo contactar con VideoCore. No se ha cambiado nada; inténtalo de nuevo más tarde.',
        'api_error' => 'VideoCore rechazó la solicitud: :message',
        'sync_failed' => 'La sincronización previa al análisis falló: :reason',
        'sync_partial' => 'La sincronización se detuvo antes de tiempo, por lo que la biblioteca está incompleta. Ejecuta el comando de nuevo en unos minutos.',
    ],
    'sync' => [
        'done' => 'Biblioteca sincronizada.',
        'skipped' => 'Hay otra sincronización en curso; se usa la biblioteca tal como está.',
    ],
    'references' => [
        'title' => 'Vídeos usados por el contenido de la tienda: :videos',
    ],
    'classification' => [
        'title' => 'Vídeos por estado',
    ],
    'bucket' => [
        'ready' => 'listo',
        'not_ready' => 'aún no está listo (subiendo o procesando)',
        'failed' => 'fallido',
        'archived' => 'archivado',
        'deleted' => 'eliminado',
        'unknown' => 'desconocido para esta cuenta (otra cuenta o un id mal escrito)',
    ],
    'audience' => [
        'lesson' => 'lección',
        'public' => 'público',
    ],
    'both_contexts' => [
        'title' => 'Vídeos usados en lecciones y en páginas públicas (no se pueden proteger hasta separarlos): :count',
    ],
    'protected_public' => [
        'title' => 'ERROR: vídeos protegidos en páginas públicas (los visitantes no pueden reproducirlos): :count',
    ],
    'unknown_videos' => [
        'title' => 'ERROR: vídeos desconocidos para esta cuenta (otra cuenta, una cuenta eliminada o un id mal escrito): :count',
    ],
    'foreign_host' => [
        'title' => 'ERROR: enlaces de inserción de VideoCore en un host distinto de VIDEOCORE_URL: :count',
    ],
    'invalid_embed' => [
        'title' => 'ERROR: enlaces del host de VideoCore que no son una dirección de inserción válida: :count',
    ],
    'other_videos' => [
        'title' => 'URL de Vimeo y YouTube aún en uso (información para una migración, no se modifican): :count',
    ],
    'non_canonical' => [
        'title' => 'URL de VideoCore que no están en forma canónica: :count',
    ],
    'missing_rules' => [
        'title' => 'Vídeos sin regla de inserción para un origen de la tienda: :count',
    ],
    'reason' => [
        'escaped_ampersand' => 'ampersand escapado',
        'signature_parameters' => 'parámetros vc_',
        'other' => 'parámetros adicionales o forma diferente',
    ],
    'fix_urls' => [
        'hint' => 'Ejecuta de nuevo con --fix-urls para reescribir estas URL.',
        'done' => 'URL reescritas: :fixed, dejadas como están: :skipped, con error: :failed.',
        'promo' => 'La URL de la página de la lección gratuita es un valor de configuración: edítala allí.',
    ],
    'rules' => [
        'hint' => 'Ejecuta de nuevo con --add-rules para añadir las reglas que faltan.',
        'done' => 'Reglas añadidas: :added, ya existentes: :present, rechazadas: :refused.',
    ],
    'next' => [
        'title' => 'Qué hacer a continuación',
        'nothing' => 'No hay nada que requiera atención.',
        'errors' => 'Corrige los vídeos que no se pueden reproducir: sustituye la URL por un vídeo listo o restaura el vídeo.',
        'foreign_host' => 'Sustituye los enlaces de otro host por vídeos de esta cuenta (en el host de VIDEOCORE_URL), o corrige VIDEOCORE_URL si es incorrecta. El paquete nunca los comprueba ni los reescribe.',
        'invalid_embed' => 'Corrige a mano los enlaces del host de VideoCore que no son una dirección de inserción válida (un puerto, datos de acceso, mayúsculas en el id, una barra final, una ruta adicional): usa el código de inserción de la biblioteca. El paquete nunca los comprueba ni los reescribe.',
        'split' => 'Asigna a las lecciones y a las páginas públicas su propio vídeo antes de proteger uno compartido.',
        'fix_urls' => 'Ejecuta con --fix-urls para limpiar las URL almacenadas.',
        'add_rules' => 'Ejecuta con --add-rules para permitir los sitios web de la tienda en estos vídeos.',
        'migrate' => 'Sube los vídeos de Vimeo y YouTube a VideoCore cuando estés listo para migrarlos.',
    ],
    'report' => [
        'exists' => 'El archivo :path ya existe. Usa --force para sobrescribirlo.',
        'directory' => 'No se puede escribir en :path: la carpeta no existe o no tiene permisos de escritura.',
        'written' => 'Informe escrito en :path.',
        'failed' => 'No se pudo escribir el informe en :path.',
    ],
];
