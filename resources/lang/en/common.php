<?php

declare(strict_types=1);

/**
 * Shared words: menu entries, entitlement and video state names, quota labels (namespace videocore::common).
 */
return [
    'menu' => [
        'videos' => 'Videos',
        'library' => 'Library',
        'analytics' => 'Analytics',
        'connection' => 'Connection',
    ],
    'entitlement' => [
        'no_current_period' => 'No current billing period.',
        'billing_inactive' => 'No active subscription.',
        'payment_pending' => 'Transfer allowance used up; waiting for payment of a transfer pack. New playback is refused until it lands.',
        'capacity_restored' => 'Transfer pack paid in this period.',
        'complimentary' => 'Complimentary plan.',
        'active' => 'Active subscription.',
        'unknown' => 'Unknown state (:code).',
    ],
    'video_states' => [
        'uploading' => 'Uploading',
        'validating' => 'Checking',
        'queued' => 'Queued',
        'processing' => 'Processing',
        'ready' => 'Ready',
        'failed' => 'Failed',
        'archived' => 'Archived',
        'deleted' => 'Deleted',
        'unknown' => 'Unknown',
    ],
    'quota' => [
        'labels' => [
            'storage' => 'Storage',
            'transfer' => 'Transfer',
        ],
        'used_of' => ':used of :limit',
        'percent' => ':percent %',
        'purchased' => 'including :bytes purchased',
        'storage_split' => 'sources :source, generated files :generated',
        'no_figures' => 'No figures: the account has no current billing period.',
    ],
];
