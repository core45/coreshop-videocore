# Library list, "used in" scanner and poster redirect

Route names: `admin.videocore.library.index` (page), `admin.videocore.library.data` (DataTables JSON),
`videocore.api.poster` (`GET admin/videocore/library/videos/{video}/poster`). All need `videocore_access`.
The detail route `admin.videocore.library.show` belongs to the video page area; the list links to it only when
`Route::has()` it.

## The page

`LibraryController::index` asks `ConnectionStatus::check()` once (the same code path and error handling as the
Connection page; the client caches `GET /account`). With an account it includes `partials/quota-cards`; without one
it shows the Connection page's own message for the state (`videocore::connection.live.messages.<state>`) and the table
still renders from the mirror. When the state is `not_configured` the page shows a notice linking to the Connection
page and no table. Slots: `@includeIf('videocore::admin.sync.status')`, `@includeIf('videocore::admin.uploads.button')`
(page header), and a "Sync now" form only when `admin.videocore.sync.run` exists and the user has `videocore_manage`.

## The table

`LibraryController::data` reads only `videocore_videos` (never the API). The account is `CurrentAccount::lastKnown()`:
the id the page remembered from `GET /account`, else the account of the newest mirror row.
Request parameters: `state` (a `VideoState` value), `unused=1`, `deleted=1`, DataTables `search`, `order`, `start`,
`length` (capped at 100, `-1` means 100). Tombstones are hidden unless `deleted=1` or `state=deleted`; a tombstone that
content still uses carries the badge "Deleted, still used". Sorting works on every column except the thumbnail and
"used in". Search is a `LIKE` on the title with `%`, `_` and `!` escaped.

## UsedInScanner

`Core45\VideoCore\Library\UsedInScanner` scans the translation column of every type in the content catalogue
(`videocore.content`; by default `webinar_translations.iframe`, `webinar_part_translations.iframe`,
`webinar_part_element_translations.iframe`, `post_translations.video`, `product_translations.video`; every locale)
with one `LIKE '%/embed/%'` query per table (independent of the number of videos) plus the config values listed in
`videocore.extra_sources`, and parses
them with `VideoCoreUrl::extractVideoIds()`.

- `map()`: `array<videoId, list<UsedInReference>>`; a reference has `type` (`ContentType`), `contentId`, `locale`,
  `title`, `editUrl` (built with `route()` only when the host route exists) and `isLessonContext()` (webinar, part,
  element) / `isPublicContext()` (product, post, promo).
- `referencesFor($videoId)`, `brokenReferences($accountId)` (videos used by content but missing from the mirror, or
  deleted, failed or archived there; one `whereIn` per 500 ids), `forget()`.
- Cache: `videocore.library.used_in_cache_seconds` (default 60, 0 disables). The package has no discovery for model
  listeners (`docs/architecture.md`), so there is no invalidation on save: a content change shows up within a minute.
  Rows cached are plain scalars, never a URL with a signature.

The partial `videocore::admin.library.used-in` takes `videoId` and prints the full reference list (type, content
link, language, audience).

## Poster redirect

`PosterController::show` order: permission; canonical lowercase UUID (else 404); `GET /account` (cached) for the
account (API failure: placeholder); the video must be in the mirror for that account (else 404, so another account's
video id never reaches the API); no poster, or a tombstone: placeholder, no API call; per-user budget; then
`VideoCoreApi::posterUrl()`. Success: 302 to the presigned URL with `Cache-Control: no-store, private`. Any API failure
or a non-http(s) URL: the inline SVG placeholder, 200, `Cache-Control: private, max-age=60`. The URL is never stored,
cached or logged. The table uses plain `<img loading="lazy">` tags and an inline data-URI placeholder for rows
without a poster, so those make no request.

Rate guard: a table page shows at most 100 thumbnails, each one API call, and the key allows 300 requests a minute in
all. Each user may fetch `videocore.library.poster_per_minute` (default 120) posters a minute; over that the user gets
the placeholder. The key is the user id, not the session id, so extra tabs do not widen the budget.

## Config keys read (defaults in code; add to `config/videocore.php`)

`videocore.library.used_in_cache_seconds` = 60, `videocore.library.poster_per_minute` = 120.
