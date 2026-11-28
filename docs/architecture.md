# Package architecture (read this before you add anything)

This is the only file an area builder needs besides the API contract (`docs/api/v1.md` in the
VideoCore repository) and `client.md` / `host-integration-map.md` in this directory. The package is
laid out so that the areas (sync, library and video pages, upload modal, analytics, customer player)
can be built at the same time without editing the same file. **If you think you must edit a file
that is not in the "yours" column below, stop and report it.**

## Directory layout

```
packages/coreshop-videocore/
  composer.json              requires league/uri ^7.10 and psr/clock ^1.0 besides illuminate/*
  config/videocore.php
  database/migrations/       one file per table, dated; the next free name is after 2026_11_22_160000
  docs/                      one file per area, see "Documentation" below (reviews/ holds review notes)
  resources/
    lang/{en,pl}/            one file per area: adopt, analytics, attachment, common, connection, library, permissions, picker, player, sync, uploads, videos
    views/admin/             layout.blade.php, connection.blade.php, partials/, then one folder per area
  routes/
    admin.php                the admin group (do not edit)
    admin/                   analytics.php, connection.php, library.php, picker.php, sync.php, uploads.php, videos.php   <- one file per area
    customer.php             the customer group (do not edit)
    customer/                player.php                                                 <- one file per area
    webhooks.php             the webhook receiver route (outside the admin and customer groups)
  src/
    Adopt/                   videocore:adopt analysis, report and fixers
    Analytics/               analytics queries, endpoints, per-video summary
    Api/                     Transport, VideoCoreClient, VideoCoreAnalyticsClient, Reason          (client; do not touch)
    Attachment/              VideoAttachment, AttachmentContext, AttachmentBatch, AttachmentResult
    Contracts/               VideoCoreApi, VideoCoreAnalyticsApi, ScheduledTask, ModelListener
    Console/                 *Command.php: artisan commands, discovered (Console/Webhooks/ for webhook helpers)
    Data/                    immutable API results (Video, Tombstone, Account, ...)
    Database/Factories/      model factories
    Doctor/ Doctor/Checks/   videocore:doctor, one class per check, discovered
    Embed/                   signer, origin helper, URL parser (see below)
    Enums/ Exceptions/
    Http/Controllers/Admin/  admin controllers; Http/Controllers/Customer/ and Http/Controllers/Webhooks/ for the others
    Library/                 library list, "used in" scanner, current account
    Listeners/               ModelListener implementations (ForgetUsedInOnContentChange)
    Mirror/                  VideoMirror, ApplyOutcome
    Models/ Models/Casts/    Eloquent models
    Picker/                  picker search
    Player/                  lesson and public player view, sign throttle, player script
    Rules/                   AttachableVideo validation rule
    Schedule/                *.php: scheduled tasks, discovered
    Support/                 small helpers (Uuid, ByteFormatter, VideoPager, EmbedRuleEnsurer, ...)
    Sync/                    synchroniser, runs, state store
    Testing/                 FakeVideoCoreApi, FakeVideoCoreAnalyticsApi
    Uploads/                 upload throttles, widget origin, upload script
    Videos/                  video page workspace, snapshots, "used in" references
    Webhooks/                receiver, signature verifier, envelope, event store, refresh
    VideoCoreServiceProvider.php   (do not edit)
tests/Feature/VideoCore/     the package tests live in the host
```

## Which files each area owns

| Area | Routes | Language files | Views | Code |
|------|--------|----------------|-------|------|
| Connection (done) | `routes/admin/connection.php` | `connection.php` | `admin/connection.blade.php` | `Http/Controllers/Admin/ConnectionController`, `Support/Connection*`, `Doctor/*` (the checks are listed under "Discovery") |
| Library (done, `docs/library.md`) | `routes/admin/library.php` | `library.php` | `admin/library/**` | `Http/Controllers/Admin/Library*`, `Http/Controllers/Admin/PosterController`, `Library/*` |
| Video page (done, `docs/video-page.md`) | `routes/admin/videos.php` | `videos.php` | `admin/videos/**` | `Http/Controllers/Admin/Video*`, `Videos/*` |
| Upload modal (done, `docs/uploads.md`) | `routes/admin/uploads.php` | `uploads.php` | `admin/uploads/**` | `Http/Controllers/Admin/Upload*`, `Uploads/*` |
| Analytics (done, `docs/analytics.md`) | `routes/admin/analytics.php` | `analytics.php` | `admin/analytics/**` | `Http/Controllers/Admin/Analytics*`, `Analytics/*`, `Contracts/VideoCoreAnalyticsApi`, `Api/VideoCoreAnalyticsClient`, `Data/Analytics/*` |
| Customer player (done, `docs/player.md`) | `routes/customer/player.php` | `player.php` | `components/player.blade.php`, `player/player.cjs` | `Http/Controllers/Customer/SignController`, `Player/*`, `Embed/*` (signer, origin, URL parser; `docs/server-side-signing.md`), `Doctor/Checks/SigningOriginCheck`, `Doctor/Checks/UnsignedProtectedVideosCheck` |
| Attachment and picker (done, `docs/attachment.md`) | `routes/admin/picker.php` | `attachment.php`, `picker.php` | `components/picker.blade.php`, `picker/*` | `Attachment/*`, `Rules/AttachableVideo`, `Picker/*`, `Http/Controllers/Admin/PickerSearchController` |
| Adopt (done, `docs/rollout.md`, `docs/rollback.md`) | | `adopt.php` | | `Adopt/*`, `Console/AdoptCommand` |
| Sync (done, `docs/sync.md`) | `routes/admin/sync.php` | `sync.php` | `admin/sync/**` | `Sync/*`, `Console/*SyncCommand.php`, `Schedule/*`, `Doctor/Checks/SyncFreshnessCheck` |
| Webhooks (done, `docs/webhooks.md`, `docs/webhook-commands.md`) | `routes/webhooks.php` | | | `Webhooks/*`, `Http/Controllers/Webhooks/WebhookController`, `Console/Webhooks*Command`, `Console/Webhooks/*`, `Schedule/PruneWebhookEventsTask`, `Doctor/Checks/WebhooksCheck` |
| API client (shared, `docs/client.md`) | | | | `Api/*`, `Contracts/VideoCoreApi`, `Data/*`, `Enums/*`, `Exceptions/*`, `Mirror/*`, `Models/*`, `Support/Uuid`, `Testing/FakeVideoCoreApi`, `Testing/FakeVideoCoreAnalyticsApi` (analytics) |
| Integration (shared, `docs/host-integration-map.md`) | | `common.php` | `admin/layout`, `admin/partials/*` | `VideoCoreServiceProvider`, `Listeners/*`, `Contracts/ModelListener`, `config/videocore.php` |

## Documentation

Files under `docs/` (reviews excluded):

- `analytics.md`: the analytics overview, per-video summary and report pages.
- `architecture.md`: this file.
- `attachment.md`: attaching a video to shop content, the picker and the attachment validation rule.
- `client.md`: the VideoCore API client, its errors and the fake.
- `host-integration-map.md`: every place the package touches the first host shop (CoreShop 9, custom Blade admin).
- `library.md`: the library list, the "used in" scanner and the poster redirect.
- `player.md`: the customer player component and the sign endpoint.
- `rollback.md`: how to take the package out of a shop again.
- `rollout.md`: putting a shop on the package, including the adopt command.
- `server-side-signing.md`: signing embeds on the server.
- `sync.md`: the mirror synchronisation (incremental, full, polling).
- `uploads.md`: the upload button, modal and ticket endpoint.
- `video-page.md`: the video detail page and its actions.
- `webhooks.md`: the webhook receiver, signature scheme and failure behaviour.
- `webhook-commands.md`: `videocore:webhooks:register`, `:status` and `:test`.

## Cross-area seams

- Library index includes `videocore::admin.sync.status` and `videocore::admin.uploads.button`.
- Row links and the upload-completed redirect use `admin.videocore.library.show` (parameter `video`, the VideoCore video id).
- The poster is `videocore.api.poster` (parameter `video`); no poster URL is ever stored.
- The detail page includes `videocore::admin.library.used-in` and `videocore::admin.analytics.video-summary` (`videoId`).
- `Videos\UsedInReferences` calls `Library\UsedInScanner::forVideo()`.
- The analytics controllers and `VideoSummaryLoader` resolve `VideoCoreAnalyticsApi` from the container (bound by default to the real client, replaced by the fake in tests).
- The picker search is `videocore.api.picker.search`; the customer sign endpoint is `customer.videocore.sign` (`POST customer/videocore/sign`).
- Host forms use `<x-videocore::picker>`; host views use `<x-videocore::player>` (anonymous components, the `videocore` view namespace).
- `tests/Feature/VideoCore/Integration/AreaSeamsTest.php` guards all of the above.

## Config keys

`url`, `api_key`, `embed_secret`, `origins`, `timeout`, `connect_timeout`, `retry.max_wait_seconds`,
`cache.account_seconds`, `cache.analytics_seconds`, `sync.interval_minutes`, `sync.overlap_seconds` (300),
`sync.full_at` (03:17), `sync.full_confirm_limit` (200), `sync.poll_limit` (50), `sync.max_pages` (1000), `sync.web_budget_seconds` (20),
`sync.max_seconds` (1500), `library.used_in_cache_seconds` (60), `library.poster_per_minute` (120), `library.poster_hosts` (empty),
`uploads.completed_per_minute` (20), `sign.mode` (`auto`), `sign.bind_ip` (false), `sign.per_minute` (60), `sign.server_per_minute` (100),
`webhooks.enabled` (false), `webhooks.secret`, `webhooks.previous_secret`, `webhooks.path` (`videocore/webhook`),
`webhooks.tolerance_seconds` (300), `webhooks.max_body_bytes` (262144), `webhooks.per_minute` (600), `webhooks.api_timeout` (5),
`permissions.access`, `permissions.manage`.
Every `config('videocore.*')` call in `src/` has its key and default in `config/videocore.php`.

Words used by more than one area (state names, menu entries, entitlement labels, quota labels) are in
`common.php`. Add to it only when a second area needs the same word; otherwise keep it in your own file.

## Naming rules

- Namespace `Core45\VideoCore\`, PSR-4 on `src/`. One class per file, file name = class name.
- Admin route names: `admin.videocore.<area>.<action>`, URIs `admin/videocore/<area>/...`. The group
  already adds the prefix `admin/videocore` and the name prefix `admin.videocore.`, so in
  `routes/admin/library.php` write `Route::get('library', ...)->name('library.index')`. Fixed names
  that other code relies on: `admin.videocore.connection`, `admin.videocore.library.index`,
  `admin.videocore.analytics.index` (the sidebar shows Library and Analytics only when these two
  routes exist, `Route::has()`).
- Customer route names: `customer.videocore.<action>`, URIs `customer/videocore/...`. The group
  adds `customer` and `customer.`; in `routes/customer/player.php` write
  `Route::post('videocore/sign', ...)->name('videocore.sign')`. That is the only customer route today
  (`customer.videocore.sign`); a new one follows the same shape.
- Translation keys: `videocore::<area>.<key>`, for example `__('videocore::library.title')`. Never
  `videocore::videocore.*` (that file is gone). Every key goes into both `en` and `pl`; never hard-code
  a locale list. A test (`PackageStructureTest`) fails when `pl` and `en` differ.
- Views: namespace `videocore::`, for example `videocore::admin.library.index`.
- Permissions: `videocore_access` (see pages), `videocore_manage` (change things); check them in the
  controller with `Gate::denies(...)` like `ConnectionController`.
- Tables: `videocore_<name>`. States are strings plus PHP enums, never DB ENUM columns.

## Discovery: nothing is registered by hand

`VideoCoreServiceProvider` reads these directories on every boot, so adding a file is enough:

| What | Where | Rule |
|------|-------|------|
| Artisan commands | `src/Console/*Command.php` | class extends `Illuminate\Console\Command`, instantiable |
| Doctor checks | `src/Doctor/Checks/*.php` | class implements `Doctor\Check`; tagged `videocore.doctor.checks`; order by `#[CheckOrder(n)]` (taken: 10 Configuration, 20 HttpsUrl, 30 ServerReachable, 40 KeyAccepted, 50 KeyAbilities, 60 ClockSkew, 70 Origins, 80 EmbedSecret, 85 SigningOrigin, 86 UnsignedProtectedVideos, 90 SyncFreshness, 93 LessonAccess, 94 AdminDriver, 95 Permissions, 96 DripRelease, 97 ShieldPermissions, 98 SpatieTeams, 99 CoreShop9Profile, 100 Webhooks; no attribute means 1000, after them), then class name |
| Scheduled tasks | `src/Schedule/*.php` | class implements `Contracts\ScheduledTask` (`schedule(Schedule $schedule): void`); tagged `videocore.schedule`; called when the host's `Schedule` is first resolved (`callAfterResolving`) |
| Model listeners | `src/Listeners/*.php` | class implements `Contracts\ModelListener` (`models()` lists host model classes, `handle(Model)`); attached in `boot()` to `eloquent.saved: <class>` and `eloquent.deleted: <class>`; classes missing in the host are skipped (`class_exists`). Example: `ForgetUsedInOnContentChange` drops the used-in cache. |
| Admin routes | `routes/admin/*.php` | loaded inside the admin group, alphabetical |
| Customer routes | `routes/customer/*.php` | loaded inside the customer group, alphabetical |

Only instantiable classes are picked up; interfaces and abstract classes in those directories are
skipped. The scan is one directory deep. A host or a test may still tag its own service in
`videocore.doctor.checks` or `videocore.schedule`; it runs after the discovered ones.

Route files are loaded with `require` on every boot, so nothing depends on route caching (the host
forbids `route:cache`). They are registered in `boot()`, before the host's catch-all
`Route::any('{link}')`. The admin and customer groups copy the host's `admin.` and `customer.` groups in
`routes/web.php` exactly (web group, localized wrapper, prefix, name prefix, middleware); a test compares
the middleware stacks with the host's own routes.

## Views for admin pages

```blade
@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::library.title'))
@section('videocore-actions') <a class="btn btn-primary" href="...">...</a> @endsection   {{-- optional --}}
@section('videocore-content')
    @include('videocore::admin.partials.quota-cards', ['account' => $account])
    ...
@endsection
```

- `videocore::admin.layout` extends the host's `layouts.admin` and adds the page header and the package
  flash messages. The host layout already prints `session('message')` (green) and validation errors.
  The package adds `session('videocore_status')` (success), `session('videocore_notice')` (info) and
  `session('videocore_error')` (danger).
- `partials/quota-cards` (storage and transfer side by side, needs an `Account`) and
  `partials/quota-card` (one `QuotaCard`) are shared; the connection page uses `quota-card`.
- Numbers shown to people use `number_format($n, 0, ',', ' ')`; byte sizes use `Support\ByteFormatter`.

## The sidebar

The host sidebar (`resources/views/admin/partials/sidebar.blade.php`) has a "Videos" dropdown with
Library, Analytics and Connection. Each entry needs `videocore_access`; Library and Analytics appear
only when `admin.videocore.library.index` / `admin.videocore.analytics.index` exist.

## The API client

See `client.md`. In short: type-hint `Contracts\VideoCoreApi`; use `Support\VideoPager` to walk pages,
`Support\EmbedRuleEnsurer` to add a rule with exact path settings, and `Testing\FakeVideoCoreApi` in tests.
The fake follows the amended contract (list items carry `embed_rules`, `signing_secret_missing` unless
`withSigningSecret()`, and so on).

## The mirror

Table `videocore_videos`, model `Core45\VideoCore\Models\VideoCoreVideo`, written only through
`Core45\VideoCore\Mirror\VideoMirror` (one instance per VideoCore account id).

```php
$mirror = VideoMirror::forAccount($accountId);       // every query carries account_id
$mirror->applyItem($video);                          // Video from listVideos()/getVideo() -> ApplyOutcome
$mirror->applyTombstone($tombstone);                 // Tombstone from listVideos(updatedSince: ...)
$mirror->find($videoId); $mirror->findMany($ids);    // lookups for the picker and the player
$mirror->query()->whereNull('deleted_at_remote');    // listings
$mirror->forget($videoId);                           // a confirmed 404 video_not_found
$mirror->clearAccount();                             // credential change
VideoMirror::purgeOtherAccounts($currentAccountId);  // GET /account reported another account id
```

Rules (contract section 14): apply an item only when its `updated_at` is not older than the stored
`remote_updated_at` (equal applies); an item replaces the video and its rules. A tombstone keeps the row
(`state` deleted, `deleted_at_remote` set) so "used in" can warn; a tombstone for an unseen id creates a
minimal row with a null title. **Deleted is terminal**: the contract says a deleted video cannot be
undone, so a tombstoned row ignores a later item that is not itself `deleted`, even a newer one.

Columns: `account_id`, `video_id` (unique together), `title` (nullable), `state` (the raw string; the
model reads it as `VideoState`, `Unknown` for codes this client does not know, and `state_code` is the raw
code), `duration_seconds` (float), `source_bytes`, `width`, `height` (integers, null per the contract's
null rules), `has_poster`, `require_signed_embed`, `embed_enabled`, `failure_reason`, `embed_rules` (the
contract's rule list as JSON), `remote_updated_at`, `deleted_at_remote`, `synced_at`. There is no poster
URL and nothing that could hold a signed URL: fetch a poster with `VideoCoreApi::posterUrl()` when needed.
`remote_updated_at`, `deleted_at_remote` and `synced_at` are stored as UTC wall-clock time and read as UTC
(`Models\Casts\UtcTimestamp`), whatever `app.timezone` is (the shop runs in `Europe/Warsaw`).

## Testing

- Tests live in the host: `tests/Feature/VideoCore/*Test.php`, Pest, `uses(TestCase::class)`
  (`RefreshDatabase` when the database is touched). Prefix global helper functions with your area name:
  Pest loads every test file into one process, so two files with a function of the same name break the run.
- `FakeVideoCoreApi` replaces the API: `app()->instance(VideoCoreApi::class, new FakeVideoCoreApi)`.
- Mirror rows: `VideoCoreVideo::factory()` (`Core45\VideoCore\Database\Factories\VideoCoreVideoFactory`,
  autoloaded with the package because it is under `src/`). States: `forAccount($id)`, `inState($stateOrCode)`,
  `tombstone()`, `unpublished()`. For rows built from API data use `VideoMirror::applyItem()` with
  `Video::fromArray(...)`; fixtures are in `tests/Feature/VideoCore/fixtures/`.
- The admin routes are registered unprefixed in tests, so pages that need the locale middleware out of the
  way use `withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class])`
  (see `ConnectionPageTest`). Never let a test reach a real server: `Http::preventStrayRequests()`.
- Before you finish: `vendor/bin/rector process <paths> --dry-run`, read it, apply, `vendor/bin/pint <paths>`,
  `vendor/bin/phpstan analyse`, then `php artisan test --compact`.

## Embedding helpers (`src/Embed/`)

Classes for putting a VideoCore video on a page, all plain value helpers with no HTTP and no database:

- `Embed\EmbedSigner` signs an embed for a video that requires a signed embed: `new EmbedSigner($secret)`
  then `sign($videoId, $origin, $visitorAddress = null, $lifetimeSeconds = 300): SignedEmbed`. The result's
  `toQuery()` gives the `vc_exp`, `vc_sig` and `vc_ip` parameters. It refuses (never repairs) a bad video id,
  a non-canonical origin, a bad address or a lifetime above the maximum, throwing `InvalidEmbedInputException`.
  `EmbedSigner::MAX_LIFETIME_SECONDS` (300) mirrors the VideoCore platform default signature lifetime of
  300 seconds; if the platform default changes, change it there too. The secret never leaves the object
  (no accessor, debug output or serialisation).
- `Embed\EmbedOrigin` canonicalises origins like VideoCore does: `normalize($value): ?string`,
  `isCanonical($value)`, `fromRequest($request): ?string` (the visitor's browser origin, behind the proxy)
  and `isAllowed($origin, $configuredOrigins)`.
- `Embed\VideoCoreUrl` parses an embed URL of the configured VideoCore host: `tryParse($value, $baseUrl): ?self`,
  `extractVideoIds($text, $baseUrl)`, `videoId()`, `canonical()` (video id and player options only, never any
  `vc_*` parameter, so a stored value cannot carry a signature) and `withSignature($queryParameters)` (for
  immediate use only, never stored).
