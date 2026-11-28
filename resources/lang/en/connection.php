<?php

declare(strict_types=1);

/**
 * Connection page (namespace videocore::connection).
 */
return [
    'title' => 'VideoCore connection',
    'intro' => 'This page shows whether the shop is configured to talk to VideoCore and the live state of the connection. Secrets are set in the server environment and are never displayed here.',
    'setting' => 'Setting',
    'status' => 'Status',
    'configured' => 'configured',
    'missing' => 'missing',
    'settings' => [
        'url' => 'VideoCore URL',
        'api_key' => 'API key',
        'embed_secret' => 'Embed signing secret',
        'origins' => 'Shop origins',
    ],
    'embed_secret_hint' => 'Without an embed signing secret the shop offers protection level 1 only.',
    'live_status' => 'Live status',
    'live' => [
        'check_again' => 'Check again',
        'open_panel' => 'Open the VideoCore panel',
        'request_id' => 'Request id: :id',
        'http_error' => 'HTTP :status, code :reason',
        'retry_after' => 'Try again in :seconds seconds.',
        'messages' => [
            'connected' => 'Connected to VideoCore.',
            'billing_inactive' => 'Connected, but the VideoCore account has no active subscription. Playback and uploads are refused until billing is active again. Manage billing in the VideoCore panel.',
            'not_configured' => 'The shop is not connected: the VideoCore URL or the API key is not set. Set VIDEOCORE_URL and VIDEOCORE_API_KEY in the server environment.',
            'key_invalid' => 'VideoCore does not accept the API key. Check VIDEOCORE_API_KEY in the server environment.',
            'key_revoked' => 'The API key was revoked in VideoCore. Create a new key in the VideoCore panel and update VIDEOCORE_API_KEY.',
            'key_expired' => 'The API key has expired. Create a new key in the VideoCore panel and update VIDEOCORE_API_KEY.',
            'account_suspended' => 'The VideoCore account is suspended. Contact VideoCore support.',
            'key_owner_problem' => 'The user who created this API key is suspended or no longer belongs to the account. Create a new key with an active user.',
            'ability_missing' => 'The API key lacks a permission the shop needs. Create a key with all abilities in the VideoCore panel.',
            'rate_limited' => 'VideoCore is limiting requests from this shop for a moment.',
            'maintenance' => 'VideoCore is in maintenance. Try again later.',
            'usage_unavailable' => 'VideoCore cannot read the usage figures right now. Try again in a moment.',
            'unreachable' => 'VideoCore cannot be reached. Check the URL and the network connection of the server, then check again.',
            'unexpected_error' => 'VideoCore answered with an unexpected error. If it persists, quote the request id to VideoCore support.',
        ],
        'labels' => [
            'account' => 'Account',
            'api_key' => 'API key',
            'plan' => 'Plan',
            'entitlement' => 'Subscription state',
            'uploads' => 'Uploads',
            'period' => 'Billing period',
        ],
        'no_plan' => 'none',
        'uploads_allowed' => 'allowed',
        'uploads_blocked' => 'not allowed',
    ],
];
