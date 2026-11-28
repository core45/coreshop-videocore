<?php

declare(strict_types=1);

/**
 * The `videocore:adopt` command (namespace videocore::adopt).
 */
return [
    'mode' => [
        'report' => 'Report only: nothing in the content or at VideoCore is changed.',
        'changes' => 'Changes were requested: only the options you gave are applied.',
    ],
    'cannot_run' => [
        'not_configured' => 'VideoCore is not configured: set VIDEOCORE_URL and VIDEOCORE_API_KEY.',
        'unreachable' => 'VideoCore could not be reached. Nothing was changed; try again later.',
        'api_error' => 'VideoCore refused the request: :message',
        'sync_failed' => 'The sync before the scan failed: :reason',
        'sync_partial' => 'The sync stopped early, so the library is incomplete. Run the command again in a few minutes.',
    ],
    'sync' => [
        'done' => 'Library synchronised.',
        'skipped' => 'Another sync is running; using the library as it is.',
    ],
    'references' => [
        'title' => 'Videos used by the shop content: :videos',
    ],
    'classification' => [
        'title' => 'Videos by state',
    ],
    'bucket' => [
        'ready' => 'ready',
        'not_ready' => 'not ready yet (uploading or processing)',
        'failed' => 'failed',
        'archived' => 'archived',
        'deleted' => 'deleted',
        'unknown' => 'unknown to this account (another account or a mistyped id)',
    ],
    'audience' => [
        'lesson' => 'lesson',
        'public' => 'public',
    ],
    'both_contexts' => [
        'title' => 'Videos used in lessons and on public pages (cannot be protected until split): :count',
    ],
    'protected_public' => [
        'title' => 'ERROR: protected videos on public pages (visitors cannot play them): :count',
    ],
    'unknown_videos' => [
        'title' => 'ERROR: videos unknown to this account (another account, a deleted account or a mistyped id): :count',
    ],
    'foreign_host' => [
        'title' => 'ERROR: VideoCore embed links on another host than VIDEOCORE_URL: :count',
    ],
    'invalid_embed' => [
        'title' => 'ERROR: links on the VideoCore host that are not a valid embed address: :count',
    ],
    'other_videos' => [
        'title' => 'Vimeo and YouTube URLs still in use (information for a migration, not touched): :count',
    ],
    'non_canonical' => [
        'title' => 'VideoCore URLs not in canonical form: :count',
    ],
    'missing_rules' => [
        'title' => 'Videos missing an embed rule for a shop origin: :count',
    ],
    'reason' => [
        'escaped_ampersand' => 'escaped ampersand',
        'signature_parameters' => 'vc_ parameters',
        'other' => 'extra parameters or different form',
    ],
    'fix_urls' => [
        'hint' => 'Run again with --fix-urls to rewrite these URLs.',
        'done' => 'URLs rewritten: :fixed, left as they are: :skipped, failed: :failed.',
        'promo' => 'The free lesson page URL is a configuration value: edit it there.',
    ],
    'rules' => [
        'hint' => 'Run again with --add-rules to add the missing rules.',
        'done' => 'Rules added: :added, already present: :present, refused: :refused.',
    ],
    'next' => [
        'title' => 'What to do next',
        'nothing' => 'Nothing needs attention.',
        'errors' => 'Fix the videos that cannot play: replace the URL with a ready video, or restore the video.',
        'foreign_host' => 'Replace the links on another host with videos of this account (on the VIDEOCORE_URL host), or correct VIDEOCORE_URL if it is wrong. The package never checks or rewrites them.',
        'invalid_embed' => 'Correct by hand the links on the VideoCore host that are not a valid embed address (a port, login details, upper-case letters in the id, a trailing slash, an extra path): use the embed code from the library. The package never checks or rewrites them.',
        'split' => 'Give lessons and public pages their own video before you protect a shared one.',
        'fix_urls' => 'Run with --fix-urls to clean the stored URLs.',
        'add_rules' => 'Run with --add-rules to allow the shop websites on these videos.',
        'migrate' => 'Upload the Vimeo and YouTube videos to VideoCore when you are ready to move them.',
    ],
    'report' => [
        'exists' => 'The file :path already exists. Use --force to overwrite it.',
        'directory' => 'Cannot write :path: the folder does not exist or is not writable.',
        'written' => 'Report written to :path.',
        'failed' => 'Could not write the report to :path.',
    ],
];
