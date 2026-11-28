# Configuration

Every key lives in `config/videocore.php` (publish it with `php artisan vendor:publish --tag=videocore-config`)
and is documented there. This page groups the keys that adapt the package to a shop, and gives two complete
profiles. Secrets (`VIDEOCORE_API_KEY`, `VIDEOCORE_EMBED_SECRET`, `VIDEOCORE_WEBHOOK_SECRET`) always come from
the environment.

## Environment variables

Only these keys are read from the environment; everything else is set in the published `config/videocore.php`.

| Variable | Config key | Default | Meaning |
|----------|------------|---------|---------|
| `VIDEOCORE_URL` | `url` | none | Base URL of the VideoCore platform (HTTPS only). The client calls `{url}/api/v1`. |
| `VIDEOCORE_API_KEY` | `api_key` | none | Server-side API key (`vcak_...`), sent only as `Authorization: Bearer`. |
| `VIDEOCORE_EMBED_SECRET` | `embed_secret` | none | Signing secret for protected embeds; empty means protection level 1 only. |
| `VIDEOCORE_ORIGINS` | `origins` | origin of `APP_URL` | Comma separated public origins of the shop (scheme and host, no path). |
| `VIDEOCORE_TIMEOUT` | `timeout` | `10` | HTTP request timeout, seconds. |
| `VIDEOCORE_CONNECT_TIMEOUT` | `connect_timeout` | `3` | HTTP connect timeout, seconds. |
| `VIDEOCORE_SIGN_MODE` | `sign.mode` | `auto` | Who signs lesson embeds: `auto`, `local` or `server` (`server-side-signing.md`). |
| `VIDEOCORE_WEBHOOKS_ENABLED` | `webhooks.enabled` | `false` | Switches the webhook receiver on. |
| `VIDEOCORE_WEBHOOK_SECRET` | `webhooks.secret` | none | Signing secret of the VideoCore webhook endpoint (`vcwh_...`). |
| `VIDEOCORE_WEBHOOK_PREVIOUS_SECRET` | `webhooks.previous_secret` | none | The old secret, accepted too while a rotation is rolled out. |
| `VIDEOCORE_WEBHOOKS_PATH` | `webhooks.path` | `videocore/webhook` | Receiver path, no leading slash. |
| `VIDEOCORE_PERMISSIONS_DRIVER` | `permissions.driver` | `auto` | `auto`, `coreshop9`, `spatie` or `none`. |
| `VIDEOCORE_ADMIN_DRIVER` | `admin.driver` | `auto` | `auto`, `blade`, `filament` or `none`. |
| `VIDEOCORE_LOCALIZATION` | `localization` | `false` | Wrap the package's web routes in mcamara/laravel-localization. |

A missing URL or key never breaks boot: the client raises `VideoCoreNotConfigured` when it is used and the
Connection page says so.

## Connection, cache and operational settings

These keys have no environment variable; set them in the published config.

| Key | Default | What it does |
|-----|---------|--------------|
| `retry.max_wait_seconds` | `2` | A GET is retried once after a `429` or `503` only when `Retry-After` is at most this many seconds. |
| `cache.account_seconds` | `60` | Lifetime of the cached `GET /account` (0 disables). |
| `cache.analytics_seconds` | `300` | Seconds analytics reads are cached. |
| `sync.interval_minutes` | `5` | Minutes between incremental syncs. |
| `sync.overlap_seconds` | `300` | How far each incremental sync re-reads before its watermark (contract value; never lower). |
| `sync.full_at` | `'03:17'` | Time of day (24 hour, app timezone) of the daily full sync that confirms deletions. |
| `sync.full_confirm_limit` | `200` | Most ids the full sync confirms one by one with `GET /videos/{id}` per run. |
| `sync.poll_limit` | `50` | Most processing videos one poll refreshes. |
| `sync.max_pages` | `1000` | Most pages one listing run walks before it stops as a paging failure. |
| `sync.web_budget_seconds` | `20` | Seconds a "Sync now" click may spend before the rest goes to the queue. |
| `sync.max_seconds` | `1500` | Seconds a scheduled or CLI sync (and the sync of `videocore:adopt`) may spend before it stops early and resumes next run, keeping its progress. The sync lock lives at least 300 s longer. |
| `library.used_in_cache_seconds` | `60` | Seconds the "used in" scan of the host content is cached (also dropped when content is saved). |
| `library.poster_per_minute` | `120` | Poster redirects one admin may request per minute. |
| `library.poster_hosts` | `[]` | Host names a poster redirect may point to; an entry starting with a dot matches a suffix; empty means any https host. **In production set this to the host of the storage that serves posters** (for example `['.cdn.example.com']`) so a redirect can never leave it. |
| `uploads.completed_per_minute` | `20` | "Upload completed" calls one admin may make per minute. |
| `sign.bind_ip` | `false` | Bind a signature to the visitor's address (`vc_ip=1`). Off, a signature is a bearer value for 300 seconds; on, it stops relaying but breaks playback when the visitor's address differs between the shop and VideoCore (IPv4 versus IPv6, mobile networks, some proxies). |
| `sign.per_minute` | `60` | Sign requests one customer may make per minute. A lesson page loads several players at once: keep it well above the number of videos on a page. |
| `sign.server_per_minute` | `100` | Signatures the whole shop may ask VideoCore for per minute, counted only in `server` mode (VideoCore allows 120 signed-embed calls and 300 calls in all per minute per key). Over it the sign endpoint answers 429 `throttled` with `Retry-After`. Local signing is not capped. |
| `webhooks.tolerance_seconds` | `300` | Largest allowed difference between a signature timestamp and now, both ways. |
| `webhooks.max_body_bytes` | `262144` | Largest accepted request body. |
| `webhooks.per_minute` | `600` | Refused requests (bad signature, body too large) one client address may send per minute. A validly signed delivery is never limited. |
| `webhooks.api_timeout` | `5` | Request timeout, seconds, of the one API call a video event makes (clamped to 1 to 10). |
| `permissions.access`, `permissions.manage` | `videocore_access`, `videocore_manage` | Permission names checked through the Gate. |
| `admin.filament.resources` | webinar, post, product resource classes | Filament driver: the shop's resource classes that "used in" links to (class names as strings; a missing class or page yields no link). |

`webhooks.enabled` is the master switch: while false, or without a secret, the receiver answers a bare 404.
Details for sync, webhooks and signing are in `sync.md`, `webhooks.md` and `server-side-signing.md`.

### Admin endpoints keep the `web` middleware

`videocore.admin.endpoints.middleware` (and `videocore.admin.middleware` for the Blade pages) **must keep
`'web'`**. The upload ticket, upload completed, poster and picker search endpoints are state-changing or
session-bound requests that rely on the `web` group for sessions and CSRF verification; without it they are
not CSRF protected and the session user is not available. Add middleware (`auth`, `verified`, a staff
middleware) after `'web'`, never instead of it. Permissions are still checked inside every endpoint.

## Shop seams

| Key | Default | What it changes |
|-----|---------|-----------------|
| `content` | the shared CoreShop schema | Where each content type stores its translated video URL: model, translation table, foreign key, locale, URL and title columns, `lesson` or `public` context, parent type and parent key. An entry set to `null` switches the type off. Read by the "used in" scan, `videocore:adopt`, the attachment rules, the lesson player and the access rule. |
| `extra_sources` | `[]` | Config keys whose value is a public video URL (a promo page). A list of keys, or key => label (the label is translated). |
| `localization` | `false` | Wrap the package's web routes in mcamara/laravel-localization's locale prefix and middleware. Ignored when that package is not installed. |
| `admin.driver` | `auto` | `blade`, `filament`, `none` or `auto` (Filament with a registered panel, else Blade when yajra/laravel-datatables-oracle is installed, else none). An explicit `blade` without yajra stops the boot with a clear message. |
| `admin.prefix`, `admin.middleware` | `admin/videocore`, `['web', 'auth']` | URI prefix and middleware of the Blade pages (`admin.videocore.*`). |
| `admin.blade.layout` | `layouts.admin` | The host layout the Blade pages extend; they fill its `content` and `scripts` sections, so the layout must `@yield` both. |
| `admin.blade.edit_routes` | `admin.webinars.edit` and so on | Host edit pages linked from "used in". A route that does not exist yields no link. |
| `admin.endpoints.prefix`, `admin.endpoints.middleware` | `admin/videocore`, `['web', 'auth']` | The endpoints both admin drivers use: upload ticket, upload completed, poster, picker search (`videocore.api.*`). Keep `'web'` in the middleware (see above). |
| `player.prefix`, `player.name`, `player.middleware` | `customer`, `customer.videocore.`, `['web', 'auth']` | The lesson player's sign endpoint: `POST {prefix}/videocore/sign`, route `{name}sign`. |
| `player.gate` | `null` | An extra ability the customer must have to get a signature (a refusal is a 404). |
| `permissions.driver` | `auto` | `coreshop9`, `spatie`, `none` or `auto` (spatie when installed, else CoreShop 9 when its tables exist, else none). |
| `permissions.coreshop9.reference` | `setting_access` | CoreShop 9: roles holding this permission receive `videocore_access` and `videocore_manage`. |
| `permissions.spatie.guard`, `permissions.spatie.roles` | `web`, `[]` | spatie: guard of the two permissions and the roles that receive them. With an empty list no role is granted: list the roles here, or assign both permissions through Filament Shield. With spatie teams on (`permission.teams`), only global roles (team column null) are granted; `videocore:doctor` warns about a listed role that exists only inside teams. |
| `lesson_access.*` | see below | The default lesson access rule. |

### Lesson access

The sign endpoint, and the lesson player before it renders anything, ask `Contracts\LessonAccess`. The default
(`Host\DefaultLessonAccess`) refuses unless all of these hold:

1. the settings below are usable and the lesson part of `content` is valid: the chain is exactly element ->
   `webinar_part` -> `webinar` (each with its `parent_key`), and the three lesson models are distinct classes,
   none a subclass of another;
2. the subject exists, and so do its part and webinar;
3. the subject, its part and its webinar are active (`lesson_access.active_columns`);
4. a `user_webinar` row links the customer to the webinar with `access_denied` false (`lesson_access.enrolment`;
   a denied column that is configured but missing from the table refuses every enrolment);
5. drip release: when `lesson_access.release_service` resolves (`auto` tries
   `lesson_access.release_service_candidates`, by default the CoreShop `WebinarReleaseService`), the part, or an
   element's part, must be unlocked: `isUnlocked($user, $part)` with the user model and the part model.
   **Fail closed:** when `webinar_parts.webinar_release_step_id` exists but no service resolves, every part and
   element is refused and `videocore:doctor` fails.

A refused viewer sees nothing where the player would be (not even the component's slot, also when the stored
URL is not a VideoCore URL). A shop with another rule binds its own `Core45\VideoCore\Contracts\LessonAccess` in
a service provider.

**Defaults live in code.** Laravel merges a published `config/videocore.php` only one level deep, so a published
`lesson_access` array replaces the package's whole array. Every `lesson_access` key therefore has its default in
`Host\LessonAccessSettings`: a key you leave out means its default, and only a key you set to `null` switches its
check off (`enrolment.denied_column`, an `active_columns` entry, `release_service`, `release_column`). The
enrolment table and keys cannot be switched off; an empty string or another unusable value refuses every
lesson.

| Key | Default |
|-----|---------|
| `enrolment.table`, `enrolment.user_key`, `enrolment.webinar_key` | `user_webinar`, `user_id`, `webinar_id` |
| `enrolment.denied_column` | `access_denied` |
| `active_columns.webinar`, `.webinar_part`, `.webinar_part_element` | `active` |
| `release_service` | `auto` |
| `release_service_candidates` | `['App\Services\Webinar\WebinarReleaseService']` |
| `release_column` | `webinar_release_step_id` |

`videocore:doctor` prints the effective settings ("Lesson access") and fails when the catalogue is invalid, a
setting is unusable, the enrolment table or a configured column is missing, or a check is switched off while the
shop has the column it would read (`access_denied`, `active`, `webinar_release_step_id`).

### Permissions under Filament Shield

The spatie driver creates both permissions but grants them to no role by default
(`videocore.permissions.spatie.roles` is `[]`). Either list the roles there and run
`php artisan videocore:permissions`, or assign `videocore_access` and `videocore_manage` to roles in Shield's role
editor. Until one of them is done, `videocore:doctor` fails "Admin permissions" (held by no role).

Shield syncs only the permissions its role form lists. Add both names to `config/filament-shield.php`, and show
the custom permissions tab, or the next role save removes them:

```php
'shield_resource' => ['tabs' => ['custom_permissions' => true /* ... */]],
'custom_permissions' => ['videocore_access', 'videocore_manage'],
```

`videocore:doctor` checks both.

## CoreShop 9 profile

The original Blade host (CoreUI admin, yajra DataTables, its own permission tables, localized routes):

```php
// config/videocore.php (published), the keys that differ from the defaults
'localization' => true,

'admin' => [
    'driver' => 'blade',
    'prefix' => 'admin/videocore',
    'middleware' => ['web', 'auth', 'verified', 'staffmember'],
    'blade' => [
        'layout' => 'layouts.admin',
        // edit_routes: the defaults (admin.webinars.edit, admin.webinar-parts.edit,
        // admin.webinar-part-elements.edit, admin.posts.edit, admin.products.edit)
    ],
    'endpoints' => [
        'prefix' => 'admin/videocore',
        'middleware' => ['web', 'auth', 'verified', 'staffmember'],
    ],
],

'player' => [
    'prefix' => 'customer',
    'name' => 'customer.videocore.',
    'middleware' => ['web', 'auth'],
    'gate' => 'customer_panel_access',
],

'permissions' => [
    'driver' => 'coreshop9',
    'coreshop9' => ['reference' => 'setting_access'],
],

'extra_sources' => [
    'coreshop.promo_free_lesson_video_url' => 'Free lesson page',
],
```

Requires `yajra/laravel-datatables-oracle`, `mcamara/laravel-localization` and `astrotomic/laravel-translatable`.
The package defaults are generic: without this profile the sign endpoint has no customer gate and the admin
routes have no staff middleware. When the `coreshop9` permission driver resolves, `videocore:doctor` warns
("CoreShop 9 profile") while `player.gate` is null or `staffmember` is in neither `admin.middleware` nor
`admin.endpoints.middleware`.
Note that the default access rule is stricter than the shop's own lesson page: it also checks `access_denied` and
the `active` flags.

## Filament profile

A Filament 5 shop with Filament Shield and spatie/laravel-permission:

```php
'admin' => [
    'driver' => 'filament', // or leave 'auto'
    'endpoints' => [
        'prefix' => 'admin/videocore',
        'middleware' => ['web', 'auth'],
    ],
],

'player' => [
    'prefix' => 'dashboard',
    'name' => 'dashboard.videocore.',
    'middleware' => ['web', 'auth', 'verified'],
    'gate' => null,
],

'permissions' => [
    'driver' => 'spatie', // or leave 'auto'
    // The default is no role at all: name the roles that get both permissions, or leave the list empty and
    // assign videocore_access and videocore_manage through Filament Shield.
    'spatie' => ['guard' => 'web', 'roles' => ['super_admin', 'admin']],
],

// Shops with drip release: nothing to set; 'release_service' => 'auto' finds
// App\Services\Webinar\WebinarReleaseService. Run php artisan videocore:doctor to confirm.
```

Then list both permissions in `filament-shield.custom_permissions` (above) and register the plugin in the
panel. yajra DataTables is not needed.
