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

    /**
     * Admin permissions. `access` opens the Videos pages and the picker, `manage` allows every change.
     * Both are checked through the Gate (`$user->can()`), whatever the driver.
     *
     * driver: how the two permissions are installed (package migration, `php artisan videocore:permissions`):
     *   - `auto` (default): `spatie` when spatie/laravel-permission is installed, otherwise `coreshop9`
     *     when the tables `permissions`, `permission_role` and `roles` exist, otherwise `none`;
     *   - `coreshop9`: CoreShop 9 permission tables; both permissions are granted to every role that holds
     *     `coreshop9.reference`;
     *   - `spatie`: spatie/laravel-permission, guard `spatie.guard`, granted to the roles in `spatie.roles`;
     *   - `none`: nothing is installed; the host defines the two abilities itself (Gate::define), and an
     *     undefined ability is denied.
     */
    'permissions' => [
        'access' => 'videocore_access',
        'manage' => 'videocore_manage',
        'driver' => env('VIDEOCORE_PERMISSIONS_DRIVER', 'auto'),
        'coreshop9' => [
            // Every role holding this permission is granted the two package permissions.
            'reference' => 'setting_access',
        ],
        'spatie' => [
            'guard' => 'web',
            // Role names that are granted both permissions. Empty by default: no role is granted; list roles here,
            // or assign both through Filament Shield. With spatie teams on, only global roles (team null) are granted.
            'roles' => [],
        ],
    ],

    /**
     * The content catalogue: every content type that stores a video URL in a translation table. The
     * defaults are the shared CoreShop schema; most shops set nothing. Set an entry to null to switch a
     * type off (it is then never scanned and cannot be a lesson subject).
     *
     *   - model: the Eloquent model (Astrotomic translatable); a class that does not exist is ignored;
     *   - translation_table, foreign_key, locale_column: where the translated values live;
     *   - url_column: the column holding the video URL; title_column: the column shown as its name;
     *   - context: `lesson` (shown only to customers who own the webinar) or `public`;
     *   - parent, parent_key: the parent type and the column on this model holding its id (a part belongs to
     *     a webinar, an element to a part). The lesson access rule walks this chain.
     *
     * The three lesson types must keep the keys webinar, webinar_part and webinar_part_element.
     */
    'content' => [
        'webinar' => [
            'model' => 'App\\Models\\Webinar',
            'translation_table' => 'webinar_translations',
            'foreign_key' => 'webinar_id',
            'url_column' => 'iframe',
            'title_column' => 'name',
            'context' => 'lesson',
            'parent' => null,
            'parent_key' => null,
        ],
        'webinar_part' => [
            'model' => 'App\\Models\\WebinarPart',
            'translation_table' => 'webinar_part_translations',
            'foreign_key' => 'webinar_part_id',
            'url_column' => 'iframe',
            'title_column' => 'name',
            'context' => 'lesson',
            'parent' => 'webinar',
            'parent_key' => 'webinar_id',
        ],
        'webinar_part_element' => [
            'model' => 'App\\Models\\WebinarPartElement',
            'translation_table' => 'webinar_part_element_translations',
            'foreign_key' => 'webinar_part_element_id',
            'url_column' => 'iframe',
            'title_column' => 'name',
            'context' => 'lesson',
            'parent' => 'webinar_part',
            'parent_key' => 'webinar_part_id',
        ],
        'post' => [
            'model' => 'App\\Models\\Post',
            'translation_table' => 'post_translations',
            'foreign_key' => 'post_id',
            'url_column' => 'video',
            'title_column' => 'title',
            'context' => 'public',
            'parent' => null,
            'parent_key' => null,
        ],
        'product' => [
            'model' => 'App\\Models\\Product',
            'translation_table' => 'product_translations',
            'foreign_key' => 'product_id',
            'url_column' => 'video',
            'title_column' => 'name',
            'context' => 'public',
            'parent' => null,
            'parent_key' => null,
        ],
    ],

    /**
     * Config keys whose value is a video URL shown on a public page (for example a promo page). Either a
     * list of keys or a map of key => label; a label is passed through the translator. These values are
     * scanned for "used in" and by videocore:adopt, and are never rewritten.
     */
    'extra_sources' => [],

    /**
     * Wrap the package's web routes in mcamara/laravel-localization's locale prefix and middleware
     * (localeSessionRedirect, localizationRedirect, localeViewPath, localize). Used only when that package
     * is installed. Off by default; the CoreShop 9 profile turns it on.
     */
    'localization' => (bool) env('VIDEOCORE_LOCALIZATION', false),

    /**
     * The shop admin.
     *
     *   - driver: `auto` (default: `filament` when Filament is installed and a panel is registered,
     *     otherwise `blade`), `blade` (the package's own Blade pages; needs yajra/laravel-datatables-oracle),
     *     `filament` (the Filament plugin, registered in the host panel) or `none` (no admin pages);
     *   - prefix, middleware: URI prefix and middleware of the Blade pages (route names `admin.videocore.*`);
     *     the CoreShop 9 profile uses ['web', 'auth', 'verified', 'staffmember'];
     *   - blade.layout: the host layout the Blade pages extend (section `content`);
     *   - blade.edit_routes: route names of the host edit pages, linked from "used in" (called with the id);
     *   - endpoints: the JSON and redirect endpoints that both the Blade pages and the Filament plugin use
     *     (upload ticket, upload completed, poster, picker search; route names `videocore.api.*`),
     *     loaded for `blade` and `filament`. Permissions are checked inside each endpoint.
     */
    'admin' => [
        'driver' => env('VIDEOCORE_ADMIN_DRIVER', 'auto'),
        'prefix' => 'admin/videocore',
        'middleware' => ['web', 'auth'],
        'blade' => [
            'layout' => 'layouts.admin',
            'edit_routes' => [
                'webinar' => 'admin.webinars.edit',
                'webinar_part' => 'admin.webinar-parts.edit',
                'webinar_part_element' => 'admin.webinar-part-elements.edit',
                'post' => 'admin.posts.edit',
                'product' => 'admin.products.edit',
            ],
        ],
        'endpoints' => [
            'prefix' => 'admin/videocore',
            'middleware' => ['web', 'auth'],
        ],
        // Filament driver: the shop's resource classes whose pages "used in" links to. Class names as strings;
        // a class or page the shop does not have yields no link. A part links to its webinar's `parts` page and
        // an element to its part's `parts.elements` page.
        'filament' => [
            'resources' => [
                'webinar' => 'App\\Filament\\Resources\\Webinars\\WebinarResource',
                'post' => 'App\\Filament\\Resources\\Posts\\PostResource',
                'product' => 'App\\Filament\\Resources\\Products\\ProductResource',
            ],
        ],
    ],

    /**
     * The customer sign endpoint of the lesson player (POST {prefix}/videocore/sign, route name
     * {name}sign). `gate`: an ability the customer must also have (null: none); the CoreShop 9 profile
     * uses `customer_panel_access`. A refusal is a 404.
     */
    'player' => [
        'prefix' => 'customer',
        'name' => 'customer.videocore.',
        'middleware' => ['web', 'auth'],
        'gate' => null,
    ],

    /**
     * The default lesson access rule (Host\DefaultLessonAccess; a shop may bind its own
     * Contracts\LessonAccess). A customer may watch a lesson subject only when all of these hold:
     *
     *   - enrolment: a row in `enrolment.table` links the user and the webinar, with `enrolment.denied_column`
     *     false;
     *   - active_columns: the subject, its part and its webinar have the column true;
     *   - drip release: when `release_service` resolves, the part (an element: its part) must be unlocked
     *     (`isUnlocked($user, $part)`). `release_service` is `auto` (the first class of
     *     `release_service_candidates` that exists and has isUnlocked), a class name, or null. When the part
     *     table has `release_column` but no service resolves, every part and element is refused (fail
     *     closed), and videocore:doctor fails.
     *
     * Every key has its default in Host\LessonAccessSettings: a key left out (a published config is merged only
     * one level deep) means its default, and only an explicit null switches a check off. A denied_column that is
     * set but missing from the enrolment table refuses every enrolment. The enrolment table and keys cannot be
     * switched off.
     */
    'lesson_access' => [
        'enrolment' => [
            'table' => 'user_webinar',
            'user_key' => 'user_id',
            'webinar_key' => 'webinar_id',
            'denied_column' => 'access_denied',
        ],
        'active_columns' => [
            'webinar' => 'active',
            'webinar_part' => 'active',
            'webinar_part_element' => 'active',
        ],
        'release_service' => 'auto',
        'release_service_candidates' => [
            'App\\Services\\Webinar\\WebinarReleaseService',
        ],
        'release_column' => 'webinar_release_step_id',
    ],
];
