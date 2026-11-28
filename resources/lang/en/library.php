<?php

declare(strict_types=1);

/**
 * Library and video pages (namespace videocore::library).
 */
return [
    'title' => 'Video library',
    'list' => 'Videos',
    'untitled' => 'Untitled video',
    'poster_alt' => 'Poster of :title',
    'sync_now' => 'Sync now',
    'not_configured' => 'VideoCore is not connected yet, so there is no library to show.',
    'open_connection' => 'Open the Connection page',
    'showing_mirror' => 'The list below comes from the last synchronisation.',
    'deleted_still_used' => 'Deleted, still used',
    'columns' => [
        'poster' => 'Poster',
        'title' => 'Title',
        'state' => 'State',
        'length' => 'Length',
        'size' => 'Size',
        'protection' => 'Protection',
        'used_in' => 'Used in',
        'updated' => 'Updated',
    ],
    'protection' => [
        'protected' => 'Protected',
        'public' => 'Public',
    ],
    'filters' => [
        'all_states' => 'All states',
        'unused' => 'Not used anywhere',
        'deleted' => 'Show deleted videos',
    ],
    'broken' => [
        'title' => 'Content points at videos that cannot play',
        'intro' => 'Fix these pages: customers and visitors see an empty player.',
        'missing' => 'the video is not in your library',
        'state' => 'the video is :state',
    ],
    'used_in' => [
        'title' => 'Used in',
        'none' => 'Not used',
        'empty' => 'No page of the shop uses this video.',
        'more' => 'and :count more',
        'type' => 'Type',
        'content' => 'Content',
        'locale' => 'Language',
        'audience' => 'Shown to',
        'lesson' => 'Customers who own the lesson',
        'public' => 'Everyone',
        'types' => [
            'webinar' => 'Webinar',
            'webinar_part' => 'Webinar part',
            'webinar_part_element' => 'Webinar element',
            'post' => 'Post',
            'product' => 'Product',
            'promo' => 'Free lesson page',
        ],
    ],
];
