# Package architecture

A layout reference for `core45/coreshop-videocore`: where each kind of file lives, which mechanisms discover
files, and how the areas connect. The API client is described in `client.md`, the places a shop touches the
package in `host-integration-map.md`, and every setting in `configuration.md`.

## Directory layout

```
composer.json
config/videocore.php
database/migrations/       one dated file per table or permission change
docs/                      one file per area, see "Documentation" below
resources/
  lang/{de,en,es,fr,it,pl}/  one file per area: adopt, analytics, attachment, common, connection, filament,
                             library, permissions, picker, player, sync, uploads, videos
  views/admin/             Blade admin: layout, connection, partials/, then one folder per area
  views/components/        picker.blade.php, player.blade.php (anonymous components)
  views/filament/          Filament pages and partials
  views/picker/, views/player/   scripts and modal shared by the components
routes/
  admin.php                the Blade admin group
  admin/                   analytics.php, connection.php, library.php, sync.php, videos.php
  endpoints.php            the endpoints group both admin drivers use
  endpoints/               picker.php, poster.php, uploads.php
  customer.php             the customer group
  customer/                player.php
  webhooks.php             the webhook receiver route
src/
  Admin/                   admin driver resolution
  Adopt/                   videocore:adopt analysis, report and fixers
  Analytics/               analytics queries, endpoints, per-video summary
  Api/                     Transport, VideoCoreClient, VideoCoreAnalyticsClient, Reason
  Attachment/              VideoAttachment, AttachmentContext, AttachmentBatch, AttachmentResult
  Console/                 *Command.php artisan commands (Console/Webhooks/ holds webhook helpers)
  Contracts/               VideoCoreApi, VideoCoreAnalyticsApi, LessonAccess, ContentEditUrl, ScheduledTask, ModelListener
  Data/                    immutable API results (Video, Tombstone, Account, ...; Data/Analytics/)
  Database/Factories/      model factories
  Doctor/, Doctor/Checks/  videocore:doctor, one class per check
  Embed/                   signer, origin helper, URL parser
  Enums/, Exceptions/
  Filament/                the Filament plugin, pages, widgets and the video field
  Host/                    content catalogue, lesson access rule, edit-URL resolvers
  Http/Controllers/        Admin/, Customer/ and Webhooks/ controllers
  Library/                 library list, "used in" scanner, current account, poster redirect
  Listeners/               ModelListener implementations
  Mirror/                  VideoMirror, ApplyOutcome
  Models/, Models/Casts/   Eloquent models
  Permissions/             permission drivers and the install record
  Picker/                  picker search
  Player/                  lesson and public player view, sign throttles, player script
  Rules/                   AttachableVideo validation rule
  Schedule/                scheduled tasks
  Support/                 small helpers (Uuid, ByteFormatter, VideoPager, EmbedRuleEnsurer, RouteGroups, ...)
  Sync/                    synchroniser, runs, state store
  Testing/                 FakeVideoCoreApi, FakeVideoCoreAnalyticsApi
  Uploads/                 upload throttles, widget origin, upload script
  Videos/                  video page workspace, snapshots, "used in" references
  Webhooks/                receiver, signature verifier, envelope, event store, refresh
  VideoCoreServiceProvider.php
tests/                     Pest suite on Orchestra Testbench (see tests/README.md)
```

## Which area lives where

| Area | Routes | Language file | Views | Code |
|------|--------|---------------|-------|------|
| Connection | `routes/admin/connection.php` | `connection.php` | `admin/connection.blade.php` | `Http/Controllers/Admin/ConnectionController`, `Support/Connection*`, `Doctor/*` |
| Library (`library.md`) | `routes/admin/library.php`, `routes/endpoints/poster.php` | `library.php` | `admin/library/**` | `Http/Controllers/Admin/Library*`, `PosterController`, `Library/*` |
| Video page (`video-page.md`) | `routes/admin/videos.php` | `videos.php` | `admin/videos/**` | `Http/Controllers/Admin/Video*`, `Videos/*` |
| Upload modal (`uploads.md`) | `routes/endpoints/uploads.php` | `uploads.php` | `admin/uploads/**` | `Http/Controllers/Admin/Upload*`, `Uploads/*` |
| Analytics (`analytics.md`) | `routes/admin/analytics.php` | `analytics.php` | `admin/analytics/**` | `Http/Controllers/Admin/Analytics*`, `Analytics/*`, `Api/VideoCoreAnalyticsClient`, `Data/Analytics/*` |
| Customer player (`player.md`) | `routes/customer/player.php` | `player.php` | `components/player.blade.php`, `player/*` | `Http/Controllers/Customer/SignController`, `Player/*`, `Embed/*`, `Host/*` |
| Attachment and picker (`attachment.md`) | `routes/endpoints/picker.php` | `attachment.php`, `picker.php` | `components/picker.blade.php`, `picker/*` | `Attachment/*`, `Rules/AttachableVideo`, `Picker/*` |
| Adopt (`rollout.md`, `rollback.md`) | | `adopt.php` | | `Adopt/*`, `Console/AdoptCommand` |
| Sync (`sync.md`) | `routes/admin/sync.php` | `sync.php` | `admin/sync/**` | `Sync/*`, `Console/*SyncCommand`, `Schedule/*` |
| Webhooks (`webhooks.md`, `webhook-commands.md`) | `routes/webhooks.php` | | | `Webhooks/*`, `Http/Controllers/Webhooks/*`, `Console/Webhooks*` |
| Filament (`filament.md`) | | `filament.php` | `filament/**` | `Filament/*` |
| API client (`client.md`) | | | | `Api/*`, `Contracts/VideoCoreApi`, `Data/*`, `Mirror/*`, `Models/*`, `Testing/*` |

## Documentation

Files under `docs/`:

- `analytics.md`: the analytics overview, per-video summary and report pages.
- `architecture.md`: this file.
- `attachment.md`: attaching a video to shop content, the picker and the attachment validation rule.
- `client.md`: the VideoCore API client, its errors and the fake.
- `configuration.md`: every configuration key and environment variable, and the CoreShop 9 and Filament profiles.
- `filament.md`: the Filament plugin, its pages and the video field.
- `host-integration-map.md`: every place the package touches a CoreShop 9 shop (custom Blade admin).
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
- An area-seams test guards all of the above.

## Config keys

Every key and environment variable is documented in `configuration.md`. Every `config('videocore.*')` call in
`src/` has its key and default in `config/videocore.php`.

Words used by more than one area (state names, menu entries, entitlement labels, quota labels) are in
`common.php`; add to it only when a second area needs the same word.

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
- Translation keys: `videocore::<area>.<key>`, for example `__('videocore::library.title')`. Every key goes into every locale directory under
  `resources/lang`; never hard-code a locale list. A test fails when the locale files differ.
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
| Admin routes | `routes/admin/*.php` | loaded inside the admin group, alphabetical (Blade admin driver only) |
| Endpoint routes | `routes/endpoints/*.php` | loaded inside the endpoints group, alphabetical (Blade and Filament drivers) |
| Customer routes | `routes/customer/*.php` | loaded inside the customer group, alphabetical |

Only instantiable classes are picked up; interfaces and abstract classes in those directories are
skipped. The scan is one directory deep. A host or a test may still tag its own service in
`videocore.doctor.checks` or `videocore.schedule`; it runs after the discovered ones.

Route files are loaded with `require` on every boot, so nothing depends on route caching. They are registered in
`boot()`, before a host catch-all `Route::any('{link}')`. The admin, endpoints and customer groups take their
prefix, name prefix and middleware from `videocore.admin.*` and `videocore.player.*`.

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

The host sidebar has a "Videos" dropdown with Library, Analytics and Connection. Each entry needs `videocore_access`;
Library and Analytics appear only when `admin.videocore.library.index` / `admin.videocore.analytics.index` exist.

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
(`Models\Casts\UtcTimestamp`), whatever `app.timezone` is.

## Testing

- The suite lives in `tests/` (Pest 4 on Orchestra Testbench, in-memory sqlite); run it with `vendor/bin/pest`.
  Static analysis: `composer stan`; formatting: `composer format`. See `tests/README.md`.
- `FakeVideoCoreApi` replaces the API: `app()->instance(VideoCoreApi::class, new FakeVideoCoreApi)`.
- Mirror rows: `VideoCoreVideo::factory()` (`Core45\VideoCore\Database\Factories\VideoCoreVideoFactory`). States:
  `forAccount($id)`, `inState($stateOrCode)`, `tombstone()`, `unpublished()`. For rows built from API data use
  `VideoMirror::applyItem()` with `Video::fromArray(...)`.
- Never let a test reach a real server: `Http::preventStrayRequests()`.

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
