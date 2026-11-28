<?php

declare(strict_types=1);

/**
 * Library and video pages (namespace videocore::library).
 */
return [
    'title' => 'Biblioteca de vídeos',
    'list' => 'Vídeos',
    'untitled' => 'Vídeo sin título',
    'poster_alt' => 'Póster de :title',
    'sync_now' => 'Sincronizar ahora',
    'not_configured' => 'VideoCore aún no está conectado, por lo que no hay biblioteca que mostrar.',
    'open_connection' => 'Abrir la página Conexión',
    'showing_mirror' => 'La lista siguiente procede de la última sincronización.',
    'deleted_still_used' => 'Eliminado, aún en uso',
    'columns' => [
        'poster' => 'Póster',
        'title' => 'Título',
        'state' => 'Estado',
        'length' => 'Duración',
        'size' => 'Tamaño',
        'protection' => 'Protección',
        'used_in' => 'Usado en',
        'updated' => 'Actualizado',
    ],
    'protection' => [
        'protected' => 'Protegido',
        'public' => 'Público',
    ],
    'filters' => [
        'all_states' => 'Todos los estados',
        'unused' => 'No se usa en ningún sitio',
        'deleted' => 'Mostrar vídeos eliminados',
    ],
    'broken' => [
        'title' => 'Hay contenido que apunta a vídeos que no se pueden reproducir',
        'intro' => 'Corrige estas páginas: los clientes y visitantes ven un reproductor vacío.',
        'missing' => 'el vídeo no está en tu biblioteca',
        'state' => 'el vídeo está :state',
    ],
    'used_in' => [
        'title' => 'Usado en',
        'none' => 'Sin uso',
        'empty' => 'Ninguna página de la tienda usa este vídeo.',
        'more' => 'y :count más',
        'type' => 'Tipo',
        'content' => 'Contenido',
        'locale' => 'Idioma',
        'audience' => 'Visible para',
        'lesson' => 'Clientes que poseen la lección',
        'public' => 'Todo el mundo',
        'types' => [
            'webinar' => 'Webinar',
            'webinar_part' => 'Parte de webinar',
            'webinar_part_element' => 'Elemento de webinar',
            'post' => 'Entrada',
            'product' => 'Producto',
            'promo' => 'Página de lección gratuita',
        ],
    ],
];
