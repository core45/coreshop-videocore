## core45/coreshop-videocore

Manages VideoCore-hosted videos from a CoreShop shop admin: library, upload, video page with embed rules, analytics, connection status, and a lesson/public player. Read the `videocore-development` skill before wiring or changing video features.

- Config is `config/videocore.php`; secrets come from the environment only: `VIDEOCORE_URL` (platform base URL), `VIDEOCORE_API_KEY` (server-side key, never sent to a browser), `VIDEOCORE_EMBED_SECRET` (protected embeds; empty means protection level 1 only), `VIDEOCORE_ORIGINS` (comma separated public shop origins; defaults to the origin of `APP_URL`).
- The service provider is auto-discovered; do not add it to `bootstrap/providers.php`. Do not edit the package in `vendor/`; override through config or by binding `Core45\VideoCore\Contracts\VideoCoreApi`, `VideoCoreAnalyticsApi` or `LessonAccess`.
- Use `Core45\VideoCore\Filament\Forms\VideoCoreField` for video URL inputs in Filament forms (`->lesson()` for webinars, parts and elements; public is the default).
- Render videos with the `videocore::player` anonymous Blade component (tag `x-videocore::player`, written without angle brackets here because this file is Blade); the `context` attribute (`public` or `lesson`) is required.
- Admin access is the two Gate abilities `videocore_access` (view) and `videocore_manage` (change). Check them with `$user->can()`.
- Never call the VideoCore HTTP API directly or in tests; use the `VideoCoreApi` contract and, in tests, `Core45\VideoCore\Testing\FakeVideoCoreApi`.
- After changing the environment run `php artisan videocore:doctor`.
