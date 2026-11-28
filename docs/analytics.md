# Analytics

The analytics area shows how your videos are watched. It reads figures from the VideoCore API
(contract `docs/api/v1.md`, section 10) and displays them in the shop admin. Nothing is stored in
the shop database: every figure comes from the API (or from a short-lived cache, see "Caching").

This page has two audiences. Shop owners should read parts 1 to 5. Developers should read part 6.

## 1. What each figure means

| Figure | Meaning |
|--------|---------|
| Impressions | How many times the player was loaded on a page. |
| Views | Counted views. Includes older "playback started" views from before detailed capture began. |
| Captured views | Views from the capture start day onward. Every watch ratio below is divided by this number, not by Views. |
| Unique viewers | Distinct viewers in the period. It is counted for the whole period, so it is never the sum of the days or weeks shown beside it. |
| Time watched | Total seconds watched, shown as hours and minutes. |
| Finishes | Views that reached the end of the video. |
| Average time watched | Time watched divided by captured views, rounded to whole seconds. |
| Average percent watched | For each captured view, the share of the video watched (never above 100), averaged over captured views. A video whose length is unknown counts as 0 for each view. |
| Completion rate | Finishes divided by captured views, as a percent. |
| Play rate | Views divided by impressions, as a percent. It can exceed 100 % because older views may have no matching impression. |
| Reached 25 / 50 / 75 / 100 | Captured views that played the 25 %, 50 %, 75 % or 100 % mark. A viewer who skips ahead still counts at the later marks. |
| Retention curve | A line of 100 points. Point N is the percent of captured views that played the slice of the video from N % to N+1 % of its length. A video with no captured views has no curve. |
| Share | In the region, device and source tables: that row's views divided by the total views of the table, as a percent. |
| Region, device, source | Where views came from. Region is a country, device is desktop, mobile, tablet or TV, source is the website that embedded the player. |
| Bandwidth | Data delivered by VideoCore for your account in the period, in bytes shown with a unit (1024 steps). |

Rounding: the API computes every ratio from the unrounded totals and rounds the result to two
decimals. It never averages numbers that were already rounded. Percentages run from 0 to 100.
The shop shows numbers in the European format (space for thousands, comma for decimals).

## 2. What you can and cannot conclude

- Capture start day. Detailed watch capture began on a specific day (the capture start day shown on
  each page). Days before it have views but no watch figures, so time watched, averages, completion,
  reach, retention and the region, device and source tables only cover the days from that day on.
  When your range starts earlier, the page says so.
- Unique viewers are never a sum. They can also be partial: the server keeps the raw data needed to
  count viewers only for a limited time. When the range starts before that limit, the count covers
  only the days from the limit on, and the page marks it as partial.
- Comparison with the previous period (the period of equal length right before the one you chose)
  is shown only when the API says it is comparable. Views are not comparable when the previous
  period starts before capture began. Unique viewers are not comparable when the previous period
  starts before the viewer-count limit. In those cases no change is shown, on purpose.
- A source marked "not on the approved list" is a hint, not proof of misuse. The flag is read when
  you open the page, not when the view happened, and it matches the host name only (scheme and port
  are ignored). A site you approved after the view, or a different spelling of the host, can show up
  as not approved. A source that could not be determined is shown as unknown with no flag.
- Regions come from the VideoCore server's own resolution of the viewer's address. They are an
  estimate, and a viewer behind a VPN or proxy can be placed in another country. When the server
  cannot resolve country names, the two-letter code is shown.
- Region, device and source tables count captured views only. Their total can therefore be lower
  than the Views figure on the overview when your range starts before the capture start day.
- Bandwidth is the transfer delivered for the whole account. There is no per-video bandwidth, so
  the bandwidth page ignores the video filter and does not offer it.
- Partial months. In a monthly bandwidth view, a month only partly inside your range is marked
  partial, and its figure covers only the days inside the range.
- The range can be adjusted. The API echoes the range it used. The pages always show that range, not
  the one you typed. A custom range is clamped into the last 12 months and put in order when
  reversed, and the page tells you when it was adjusted.
- 12-month window. Nothing older than 12 months can be requested. (The previous period used for
  comparison on the overview may reach further back.)
- Null versus zero. A dash means "not measurable", for example an average when there are no captured
  views, or a play rate when there are no impressions. Zero means it was measured and nothing
  happened. The two are never mixed.

## 3. Pages and filters

All pages are GET pages in the shop admin and need the `videocore_access` permission.

| Page | Route name |
|------|-----------|
| Overview | `admin.videocore.analytics.index` |
| Videos | `admin.videocore.analytics.videos` |
| Engagement | `admin.videocore.analytics.engagement` |
| Retention | `admin.videocore.analytics.retention` |
| Regions | `admin.videocore.analytics.regions` |
| Devices | `admin.videocore.analytics.devices` |
| Sources | `admin.videocore.analytics.sources` |
| Dates | `admin.videocore.analytics.dates` |
| Bandwidth | `admin.videocore.analytics.bandwidth` |

Resolve URLs with `route('<name>')`. The overview lives at the `analytics` path under the admin
VideoCore prefix; read the registered routes (`php artisan route:list --name=videocore.analytics`)
for the full paths.

Filters live in the query string, so a filtered page can be bookmarked or shared:

| Key | Meaning |
|-----|---------|
| `range` | `7d`, `30d` (default), `90d`, `12m` or `custom`. |
| `from`, `to` | Dates (`YYYY-MM-DD`), only with `custom`. |
| `video_id` | One video. Not available on the bandwidth page. |
| `video_ids` | Retention page only: up to 5 videos, comma separated. |
| `by` | Grouping on the dates page (day, week, month) and the bandwidth page (day, month). |
| `page`, `per_page` | Paging on the videos, engagement, regions, devices and sources tables (1 to 100 rows per page). |

The Refresh action reloads the figures from the API, ignoring the cache for that request (it is not
kept in the URL).

## 4. Caching and rate limits

- Figures are cached for `videocore.cache.analytics_seconds` seconds (default 300; 0 turns caching
  off). The cache is keyed by the credential fingerprint, the endpoint and the full query, so a
  different key, filter or page never shares an entry.
- Refresh bypasses the cache for that request and stores the fresh answer.
- Failures are never cached.
- The API limits analytics to 60 requests per key per minute (contract section 4). One page may make
  several calls (for example the overview page loads more than one report), so heavy use of Refresh
  or many people on the same key can hit the limit. The page then tells you how long to wait.

## 5. Failure states

| What you see | What it means |
|--------------|---------------|
| Not configured | The shop has no VideoCore connection or API key yet. Set it up on the Connection page. |
| The key lacks `analytics:read` | The API key works but was created without the analytics ability. Abilities cannot be added to an existing key: create a new key in VideoCore with every ability the shop uses (including `analytics:read`), put it in `VIDEOCORE_API_KEY`, run `php artisan videocore:doctor`, then revoke the old key. |
| Rate limited, try again in N seconds | The 60 per minute analytics limit was reached. Wait for the stated time. |
| Unreachable | VideoCore could not be reached or answered with a server error. Try again later. |
| Invalid range or filter | The API refused a filter (for example a bad custom date). The message points at the field in the filter bar. |

None of these show a stack trace, an API key or a signed URL.

## 6. Developer notes

Everything is in `Core45\VideoCore\`. This section describes the design the area was specified
with; check the code for the final signatures.

- `Contracts\VideoCoreAnalyticsApi` is the contract: `overview`, `videos`, `engagement`,
  `retention`, `dimension(Dimension, query)`, `dates`, `bandwidth`. Every method throws only
  `VideoCoreException` subclasses (not configured, unavailable, API exception). A body that does not
  match the contract becomes an API exception with reason `unrecognised_response`.
- `Api\VideoCoreAnalyticsClient` is the real implementation. It validates the query locally first
  (no request when the contract forbids it), then calls the API through the shared `Transport`, with
  the cache described above.
- `Analytics\AnalyticsQuery` is the immutable filter object. `fromInput()` reads the page query
  string leniently, `toPageQuery()` is what the page keeps in its URL, `toApiQuery()` is what is
  sent, `assertValid()` refuses locally, `cacheKey()` ignores `refresh`.
- `Analytics\Format` formats numbers, percentages, durations and bytes for views.
- The provider binds the contract with `bindIf(VideoCoreAnalyticsApi::class, VideoCoreAnalyticsClient::class)`,
  next to the `VideoCoreApi` binding. A host or a test can override it. The analytics controllers and
  `VideoSummaryLoader` resolve the contract from the container.

- `Testing\FakeVideoCoreAnalyticsApi` is the test double: deterministic, seedable figures that follow
  the contract's range, paging, ordering and null rules, with the same failure queue and call
  assertions as `FakeVideoCoreApi`. Bind it in a test with
  `$this->app->instance(VideoCoreAnalyticsApi::class, new FakeVideoCoreAnalyticsApi())`.
  `failNextWithReason()` adds the Retry-After the API always sends (30 s for `rate_limited`, 5 s for
  `rate_limiter_unavailable`) unless a value is given. `withUnknownUploadedOn()` and
  `withUnknownUpdatedAt()` seed the null `uploaded_on` and `coverage.updated_at` states. The JSON
  fixtures in `tests/Feature/VideoCore/Analytics/fixtures` are checked against the contract rules by
  `AnalyticsFixtureInvariantsTest`.
- Data classes under `Data\Analytics\` mirror the contract JSON and keep nullable figures null.
- Tests live in the host under `tests/Feature/VideoCore/Analytics/`.
