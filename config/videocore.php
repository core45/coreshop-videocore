<?php

declare(strict_types=1);

/*
| VideoCore integration. Secrets come from the environment only; the admin pages report whether a
| value is set, never the value itself.
*/

$origin = static function (mixed $url): ?string {
    $parts = parse_url((string) $url);

    if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
        return null;
    }

    return strtolower($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''));
};

$appOrigin = $origin(env('APP_URL', 'http://localhost'));

$configuredOrigins = array_values(array_filter(array_map(
    static fn (string $value): ?string => $origin(trim($value)),
    explode(',', (string) env('VIDEOCORE_ORIGINS', '')),
)));

return [

    // Base URL of the VideoCore platform, for example https://video.example.com.
    'url' => env('VIDEOCORE_URL'),

    // Server-side API key of this shop's VideoCore account. Never sent to a browser.
    'api_key' => env('VIDEOCORE_API_KEY'),

    // Signing secret for protected embeds. When null the shop offers protection level 1 only.
    'embed_secret' => env('VIDEOCORE_EMBED_SECRET'),

    // The shop's canonical public origins (scheme and host, no path). Comma separated in the
    // environment; defaults to the origin of app.url.
    'origins' => $configuredOrigins !== [] ? $configuredOrigins : array_filter([$appOrigin]),

    // HTTP client limits, in seconds.
    'timeout' => (int) env('VIDEOCORE_TIMEOUT', 10),
    'connect_timeout' => (int) env('VIDEOCORE_CONNECT_TIMEOUT', 3),

    // A GET is retried once after a 429 or 503 only when Retry-After is at most this many seconds.
    'retry' => [
        'max_wait_seconds' => 2,
    ],

    // How long reads from VideoCore are cached, in seconds.
    'cache' => [
        'account_seconds' => 60,
        'analytics_seconds' => 300,
    ],

    // Background sync of the video list.
    'sync' => [
        // Minutes between incremental syncs.
        'interval_minutes' => 5,
        // Each incremental sync re-reads this far before its watermark (contract value; never lower).
        'overlap_seconds' => 300,
        // Time of day (24 hour, app timezone) of the daily full sync that confirms deletions.
        'full_at' => '03:17',
        // Most ids the full sync confirms individually with GET /videos/{id} per run.
        'full_confirm_limit' => 200,
        // Most videos one poll of the processing videos refreshes.
        'poll_limit' => 50,
        // Most pages one listing run walks before it stops as a paging failure (read by Support\VideoPager).
        'max_pages' => 1000,
        // Seconds a "Sync now" click in the admin may spend before it hands the rest to the queue.
        'web_budget_seconds' => 20,
        // Seconds a scheduled or CLI sync (and the sync of videocore:adopt) may spend before it stops early and
        // resumes next time, keeping its progress. The one-run-at-a-time lock always lives at least 300 s longer.
        'max_seconds' => 1500,
    ],

    // Video library.
    'library' => [
        // Seconds the "used in" scan of the host content is cached (also dropped when content is saved).
        'used_in_cache_seconds' => 60,
        // Poster redirects one admin may request per minute.
        'poster_per_minute' => 120,
        // Host names a poster redirect may point to; an entry starting with a dot matches a suffix; empty means any https host.
        'poster_hosts' => [],
    ],

    // Upload modal.
    'uploads' => [
        // "Upload completed" calls one admin may make per minute (read by Uploads\UploadCompletedThrottle).
        'completed_per_minute' => 20,
    ],

    // Customer sign endpoint of the lesson player.
    'sign' => [
        // How lesson embeds are signed: `auto` (locally when embed_secret is set, otherwise signing is off),
        // `local` (always with embed_secret) or `server` (always ask VideoCore; needs the embed:sign
        // ability on the API key). An unknown value counts as `auto`.
        'mode' => env('VIDEOCORE_SIGN_MODE', 'auto'),
        // Bind a signature to the visitor's address (vc_ip=1). Off (default): a signature is a bearer value for
        // 300 seconds, so a paying customer could relay it. On: stops that, but playback breaks when the
        // visitor's address differs between the shop and VideoCore (IPv4 versus IPv6, mobile networks, some proxies).
        'bind_ip' => false,
        // Sign requests one customer may make per minute (limits how many signatures one customer can collect;
        // a lesson page loads several players at once, so keep it well above the number of videos on a page).
        'per_minute' => 60,
        // Signatures the whole shop may ask VideoCore for per minute, counted only when VideoCore signs
        // (`server` mode). VideoCore allows 120 signed-embed calls and 300 calls in all per minute per key, so this
        // cap leaves room for the sync and the admin pages. Local signing makes no API call and is not capped.
        // Over the cap the sign endpoint answers 429 `throttled` with Retry-After. A busy shop should sign locally.
        'server_per_minute' => 100,
    ],

    // Webhook receiver: VideoCore pushes signed events so changes show up sooner (docs/webhooks.md).
    'webhooks' => [
        // Master switch. While false (or without a secret) the endpoint answers a bare 404.
        'enabled' => (bool) env('VIDEOCORE_WEBHOOKS_ENABLED', false),
        // Signing secret of the endpoint created in VideoCore (vcwh_...). Environment only.
        'secret' => env('VIDEOCORE_WEBHOOK_SECRET'),
        // The previous secret, accepted too while a rotation is rolled out. Remove it afterwards.
        'previous_secret' => env('VIDEOCORE_WEBHOOK_PREVIOUS_SECRET'),
        // Path of the receiver, without a leading slash.
        'path' => env('VIDEOCORE_WEBHOOKS_PATH', 'videocore/webhook'),
        // Largest allowed difference between a signature timestamp and now, in seconds, both ways.
        'tolerance_seconds' => 300,
        // Largest accepted request body, in bytes.
        'max_body_bytes' => 262144,
        // Refused requests (bad signature, body too large) one client address may send per minute.
        // A validly signed delivery is never limited; the signature is the defence.
        'per_minute' => 600,
        // Request timeout, in seconds, of the one API call a video event makes. Clamped to 1 to 10.
        'api_timeout' => 5,
    ],

    // Permission titles checked with the Gate.
    'permissions' => [
        'access' => 'videocore_access',
        'manage' => 'videocore_manage',
    ],
];
