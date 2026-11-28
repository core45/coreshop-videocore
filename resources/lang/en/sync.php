<?php

declare(strict_types=1);

/**
 * Sync command and sync status (namespace videocore::sync).
 */
return [
    'failure' => [
        'not_configured' => 'VideoCore is not configured: set the URL and the API key.',
        'key_refused' => 'VideoCore refused the API key (invalid, revoked or expired).',
        'account_suspended' => 'The VideoCore account or the key owner is suspended.',
        'unreachable' => 'VideoCore could not be reached.',
        'rate_limited' => 'VideoCore asked us to slow down or is under maintenance; the sync resumes next time.',
        'ability_missing' => 'The API key lacks an ability the sync needs (videos:read, account:read).',
        'api_error' => 'VideoCore answered with an unexpected error.',
        'paging' => 'The VideoCore video listing did not make progress, so the sync was stopped.',
        'state_missing' => 'The sync state table is missing: run the package migrations.',
        'time_budget' => 'the time budget ran out',
    ],
    'console' => [
        'video_and_full' => 'Use either --full or --video, not both.',
        'account_changed' => 'The VideoCore account changed: the old mirror was cleared and is being rebuilt.',
        'skipped' => 'Another sync is running; nothing to do.',
        'completed' => 'Sync (:kind) completed.',
        'partial' => 'Sync stopped early (:reason); it resumes next time.',
        'retry_after' => 'VideoCore asks to retry in :seconds seconds.',
        'counts' => 'Pages :pages, created :created, updated :updated, unchanged :ignored, deleted :tombstones.',
        'reconciliation' => 'Reconciliation: :candidates candidates, :deleted deleted, :cleared removed, :upserted refreshed, :deferred left for the next run.',
        'polled' => 'Refreshed :count videos in progress.',
    ],
    'flash' => [
        'queued' => 'The sync was queued.',
        'completed' => 'The video list is up to date.',
        'skipped' => 'Another sync is already running.',
        'partial' => 'The sync stopped early and will resume in the background.',
    ],
    'status' => [
        'title' => 'Video synchronisation',
        'never' => 'never',
        'last_success' => 'Last successful sync',
        'last_full' => 'Last full reconciliation',
        'last_counts' => 'Last run',
        'counts_line' => ':created new, :updated updated, :tombstones deleted',
        'last_error' => 'Last error',
        'sync_now' => 'Sync now',
    ],
];
