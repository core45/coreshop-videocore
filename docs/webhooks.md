# VideoCore webhooks (receiver)

VideoCore can push a signed HTTP call to the shop when a video becomes ready, fails, is archived or
deleted, or when a quota threshold is reached. The package receives those calls, proves they come from
VideoCore, drops replays and duplicates, and then **re-reads the video from the API**. The webhook body
is only a hint: nothing in it is ever written into the mirror. The scheduled sync (`docs/sync.md`) stays
on as the safety net; webhooks only make changes show up sooner.

The binding wire format is VideoCore's `docs/api/v1-webhooks.md` (commit `306764a` of the VideoCore
repository). Where this page and that contract differ, the contract wins.

## What the receiver does

`POST /videocore/webhook` (path from `videocore.webhooks.path`), route name `videocore.webhooks.receive`.

1. **Off unless switched on.** While `videocore.webhooks.enabled` is false or no secret is set, the route
   answers a bare `404`. It is always registered, so the host's catch-all page route never answers instead.
2. **No browser machinery.** The route is registered at the top level: not in the localized group, not in
   the `web` group, and without any throttle middleware. No session, no cookies, no CSRF, no auth. The
   global `TrimStrings` and `ConvertEmptyStringsToNull` middleware skip this path, so the body is verified
   untouched.
3. **Size cap.** A `Content-Length` or a body above `videocore.webhooks.max_body_bytes` gets a bare `413`
   before anything is hashed.
4. **Signature.** The raw body (`$request->getContent()`) is verified exactly as VideoCore signs it (below).
   Any failure (missing header, timestamp not digits, outside the window, wrong scheme, no match) gets a bare
   `401`. The log line names only the cause (`missing_header`, `malformed_timestamp`, `outside_tolerance`,
   `malformed_signature`, `mismatch`, `body_too_large`) and the client address.
5. **Limit on refused requests.** Only a request refused at step 3 or 4 counts against the limiter
   `videocore-webhooks` (per client address, `videocore.webhooks.per_minute` refusals in 60 s). Once an
   address is over it, its refused requests get a bare `429` and are no longer logged. **A validly signed
   request never touches the limiter and is never refused by it**, even when junk from the same address
   (every client, behind a proxy without trusted-proxy setup) has used the limit up. See "Rate limit" below.
6. **Envelope.** A signed body that is not a JSON object with a string `id` and `type` gets a bare `400`.
7. **Duplicates.** The event id **from the signed body** is inserted into `videocore_webhook_events` with
   `insertOrIgnore` on a unique index. A second delivery of the same id answers `200` and does nothing. The
   `VideoCore-Event-Id` and `VideoCore-Event-Type` headers are not signed and are never read.
8. **Account.** The body's `account_id` must equal the account the shop last confirmed under its current API
   key (`Library\CurrentAccount::lastKnown()`, no API call). Unknown or different: `200`, outcome `ignored`.
9. **Processing**, then `200` with an empty body. See the table below.

## Signature scheme (from the sender)

| Item | Value | Source (VideoCore repository) |
|------|-------|-------------------------------|
| Headers | `VideoCore-Timestamp`, `VideoCore-Signature` (also `VideoCore-Event-Id`, `VideoCore-Event-Type`, `User-Agent: VideoCore-Webhooks/1`, `Content-Type: application/json`) | `app/Api/Webhooks/DeliverWebhook.php:121-128`, `docs/api/v1-webhooks.md` §1 |
| Signed string | `{VideoCore-Timestamp}.{raw body}` (decimal unix seconds, one `.`, the body bytes) | `app/Api/Webhooks/WebhookSignature.php:29`, contract §2 |
| Algorithm | HMAC-SHA256, lowercase hex, sent as `v1=<64 hex>` | `WebhookSignature.php:20-29` |
| Key | the whole endpoint secret, `vcwh_` + 48 lowercase hex, prefix included | `app/Api/Webhooks/WebhookEndpoints.php:25,243-246`, contract §3 |
| Several entries | comma-separated list; any matching `v1=` entry is enough | `WebhookSignature.php:52`, contract §2 |
| Timestamp window | 300 s either way (`abs`) | `config/api.php:114`, `WebhookSignature.php:44-48`, contract §2 step 3 |
| Same body on every attempt | frozen payload, `JSON_UNESCAPED_SLASHES`; the timestamp and signature change per attempt | `app/Api/Webhooks/DispatchWebhookEvent.php:154`, `DeliverWebhook.php:107,119` |

The package compares each whole entry (`v1=` included) with `hash_equals`, so `V1=`, `v2=` or a bare hex
string never match. It tries `videocore.webhooks.secret` and then `videocore.webhooks.previous_secret`.
The test suite carries the contract's fixed vector (§12: secret
`vcwh_0123456789abcdef0123456789abcdef0123456789abcdef`, timestamp `1900000000`, the 211-byte
`webhook.test` body, `v1=f6711148c60e7ea419997c64b287d34ead6e42049ec1980f3e19bdb7667696af`), re-checked by
hand with `openssl dgst -sha256 -hmac` and `php -r 'echo hash_hmac(...)'`.

## What each event causes

| Event | Effect | Outcome |
|-------|--------|---------|
| `video.ready`, `video.failed`, `video.archived`, `video.deleted` | Only `data.video.id` is taken (a canonical UUID, else `ignored`). One `GET /videos/{id}`, applied like the sync's confirmation step: `state: deleted` becomes a tombstone, `404 video_not_found` removes the row, any other state replaces the row (the mirror's `updated_at` rule still applies). | `refreshed`, `tombstoned`, `forgotten` |
| `quota.threshold_reached`, `quota.capacity_restored` | Recorded with the validated `quota_type`, `threshold` and `period` fields; the cached `GET /account` is dropped so the next page shows real usage. Read the newest with `WebhookEventStore::latestAccountEvent($accountId)`. | `recorded` |
| `webhook.test` | Recorded, no API call. | `test` |
| Any other type, or `api_version` other than `v1` | Recorded, nothing else. | `ignored` |
| API failure while refreshing | Logged (class and reason code only); the next sync applies the change. | `deferred` |
| Any other error while refreshing (a bug, the database, a worker that gave up on the job) | Reported to the host's exception handler and logged with the event id, video id and exception class (never the secret or the body); the next sync applies the change. | `failed` |

The video refresh runs after the response is sent (a deferred callback on the host's default `sync`
queue, a queued job otherwise), so VideoCore gets its `2xx` at once. It lowers the request timeout to
`videocore.webhooks.api_timeout` for that one call. A row stays `pending` until the refresh finishes.
Because the sender already has its `2xx` and will not redeliver, the refresh never leaves its row
`pending` on an error: it catches every `Throwable` and records `failed`, and the job's `failed()` hook
records `failed` when the queue gives up on it (for example after `#[Timeout(30)]`).

The refresh is idempotent. Before any API call it runs one conditional `UPDATE` that succeeds only while
the row is still `pending` under the claim the job was queued for (`claim_token`). A job that waited in
the queue while a redelivery took the event over, or that runs twice, stops after that one query.

## Failure and retry behaviour

VideoCore treats only a `2xx` within 5 s as success; every other status is retried (60 s, 5 min, 15 min,
1 h, 2 h, 4 h, 8 h, 12 h with ±20 % jitter, 9 attempts over 27.35 h, up to 32.8 h with the jitter), and **15 failed attempts in a row
disable the endpoint**, after which missed events are never replayed (`config/api.php:98-111`,
`DeliverWebhook.php:194-248`, `app/Api/Webhooks/Transport/WebhookSender.php:96-100`, contract §6-8).

Therefore the receiver answers `200` for every event it accepted or deliberately ignored, including an API
failure during the refresh: answering `5xx` there would only buy a retry while an API outage (or a revoked
key) counts toward switching the endpoint off. The sync, every 5 minutes plus the 1-minute transitional
poll, catches up instead. A `401`, `413` or `429` is a failure to the sender too: a wrong secret left in
`.env` for long disables the endpoint. An unexpected error before the `200` (for example the cache, the
queue or the database being down) gives a `500`; the receiver first deletes the row it had just claimed,
so the sender's retry claims and processes the event at once. If even that delete fails, the reclaim rule
below takes over.

Rows older than 30 days are deleted daily at 03:47 (`Schedule\PruneWebhookEventsTask`, one server),
far beyond the sender's retry horizon (27.35 h, up to 32.8 h with the jitter).

## Setup for the owner

1. Run the migrations (`videocore_webhook_events`).
2. In the VideoCore owner panel open **Webhooks**, add an endpoint with the URL
   `https://<shop host>/videocore/webhook` (https, port 443, the final address; a redirect is a failure),
   and choose the events (all four video events and both quota events).
3. Copy the signing secret (`vcwh_...`, shown once) into `.env`, then enable the receiver (env names below).
4. Use **send test event** in VideoCore. The delivery log should show `200`, and the shop table a row
   with outcome `test`.

Configuration (the `webhooks` block of `config/videocore.php`, read with defaults through
`Webhooks\WebhookSettings`):

| Key | Default | Env |
|-----|---------|-----|
| `videocore.webhooks.enabled` | `false` | `VIDEOCORE_WEBHOOKS_ENABLED` |
| `videocore.webhooks.secret` | `null` | `VIDEOCORE_WEBHOOK_SECRET` |
| `videocore.webhooks.previous_secret` | `null` | `VIDEOCORE_WEBHOOK_PREVIOUS_SECRET` |
| `videocore.webhooks.path` | `videocore/webhook` | `VIDEOCORE_WEBHOOKS_PATH` |
| `videocore.webhooks.tolerance_seconds` | `300` | none (the sender's value) |
| `videocore.webhooks.max_body_bytes` | `262144` (minimum 1024) | none |
| `videocore.webhooks.per_minute` | `600` refused requests per address per minute | none |
| `videocore.webhooks.api_timeout` | `5` seconds (1 to 10) | none |

### Rate limit

`per_minute` limits **refused requests only** (a bad or missing signature, or a body over the cap), per
client address as Laravel reports it (`$request->ip()`). Behind a proxy without the host's trusted-proxy
setting every client shares the proxy's address, which is why validly signed deliveries are kept out of it:
an outsider who exhausts the limit with junk gets `429`, while VideoCore's real deliveries still get `200`.
Before this design one unsigned flood of 10 requests a second made VideoCore's deliveries `429`, and 15 such
failures in a row disable the endpoint for good (security review 2, M1).

What an attacker can force:

- **Junk.** Every junk request is answered before the events table and the API are touched. The work it
  costs is reading the body (bounded by `max_body_bytes`, `post_max_size` and the web server), at most one
  HMAC-SHA256 over at most `max_body_bytes` per configured secret (two while `previous_secret` is set):
  about 0.8 ms for 256 KiB (measured on the development machine), plus one or two operations on the host's
  rate-limiter cache store (the default cache store, which is the database unless the host configures
  otherwise). That is acceptable. An oversized body is refused on its length before any hashing. A validly
  signed delivery never touches the limiter store. Laravel itself decodes a JSON body once when it builds the request, before any package
  code runs; that is bounded the same way.
- **Validly signed floods.** Only VideoCore holds the secret. A captured delivery replayed within the 300 s
  window carries the same event id, so the duplicate guard answers it with one indexed insert and nothing
  else; outside the window it is a `401`.

The limiter cannot be a defence against an attacker who rotates addresses; the signature is the defence.

## Doctor check

`php artisan videocore:doctor` has a "Webhooks" line (`Doctor\Checks\WebhooksCheck`, after the sync check):

| State | Result |
|-------|--------|
| Disabled | OK, "webhooks are disabled; the shop syncs by schedule only" |
| Enabled without a secret | FAIL |
| Enabled, the receiver's absolute URL is not https (outside `local` and `testing`) | FAIL |
| Enabled, the events table is missing | FAIL (run the migrations) |
| Enabled, no event ever accepted, or the last one older than a day | WARN: "VideoCore may have disabled the endpoint after repeated failures: check the Webhooks page in VideoCore and send a test event" |
| Otherwise | OK with the time of the last event in the shop timezone |

An event counts as accepted when its row finished as anything but `ignored`, `deferred` or `failed`. Its
time is `received_at`, the time of first receipt, which a reclaim never moves. The secret is never printed.

## Stuck rows and the poll

Each row keeps two times: `received_at`, the first receipt (never moved), and `claimed_at`, when the
current claim was taken or its refresh started. A claim also writes a random `claim_token`.

**Reclaim rule.** A redelivery of an event whose row is still `pending` and was claimed more than
`WebhookSettings::stuckAfterSeconds()` ago takes it over: one conditional `UPDATE` writes a new
`claimed_at` and token, so exactly one of several concurrent redeliveries wins, and the refresh runs
again. A finished row stays a no-op. (Rows from before `claimed_at` existed are judged by `received_at`.)

The threshold is the refresh's worst case plus a margin, capped below the sender's earliest first retry:

- The refresh is one `GET /videos/{id}`. The transport tries it at most twice, each attempt bounded by
  `api_timeout` (connect time included), with a wait of at most `videocore.retry.max_wait_seconds`
  (at least 1 s) in between: worst case `2 × api_timeout + wait`.
- Plus a 10 s margin, so a refresh that is genuinely still running is not started a second time.
- At most 45 s. The sender's first retry comes 60 s ± 20 % after a failed attempt and is never early,
  so at least 48 s later; 3 s are left for whole-second timestamps and network arrival. `api_timeout` is
  capped at 10 s for the same reason.
- With the defaults (`api_timeout` 5 s, wait 2 s): 2 × 5 + 2 + 10 = **22 s**. With `api_timeout` 10:
  32 s. Only a `max_wait_seconds` above 15 reaches the 45 s cap; a refresh slower than the threshold may
  then run twice, which is harmless (the refresh is idempotent) and costs one extra API call.

The previous rule (60 s, measured from `received_at`) swallowed about half of all first retries, those
arriving 48 to 60 s after the failure, and the next retry came 5 minutes later (security review 2, L2).

The daily prune leaves a `pending` row alone until it is a day old (and, as for every row, until the
30-day retention has passed). VideoCore retries only failed deliveries, so whatever goes wrong after a
`200` is recorded as `failed` (above) and healed by the scheduled sync.

**Poll back-off.** While webhooks are enabled, the scheduler skips the every-minute transitional poll
(`Schedule\SyncPollTask`) only when both hold:

- a video event first received (`received_at`) in the last ten minutes was handled (`refreshed`,
  `tombstoned` or `forgotten`);
- no video refresh ended `deferred` or `failed` in the last ten minutes (by `processed_at`, so a
  redelivered old event that fails now counts).

After a failed or deferred refresh the poll therefore runs for ten minutes, and without a recent event it
runs as before, so the safety net never goes away.

## Rotating the secret

VideoCore has **no overlap window**: after "rotate secret" every attempt, retries of older events included,
is signed with the new secret only (`WebhookEndpoints.php:25-30`, contract §3). `previous_secret` cannot
close the gap between rotating and updating `.env`; it covers attempts already signed with the old secret.

1. Rotate in VideoCore and copy the new secret.
2. In `.env`, move the old value to the previous secret and put the new one in the secret. Reload PHP
   (and `config:clear` if a config cache exists).
3. Attempts that failed with `401` in between are retried by VideoCore (first after about 60 s).
4. After a few minutes remove the previous secret.

## Troubleshooting

- **Delivery log shows `404`.** The receiver is disabled or has no secret, or the path differs from the URL
  registered in VideoCore.
- **`401`, log reason `mismatch`.** The secret in `.env` is not the endpoint's current one (rotated, or
  copied without the `vcwh_` prefix). A proxy that rewrites the body also causes it.
- **`401`, log reason `outside_tolerance`.** The shop's clock is more than 300 s off; check NTP
  (`videocore:doctor` shows the clock difference to VideoCore).
- **`401`, reason `missing_header`.** Something in front of the shop strips the `VideoCore-*` headers.
- **`413`.** A body above `max_body_bytes`; raise it.
- **`429`.** The address had more than `per_minute` refused requests in the last minute; the request was
  refused anyway (a validly signed delivery is never answered `429`). Look for the earlier `401` causes.
- **`200` but nothing changes.** Look at the row's outcome: `ignored` means another or an unknown account
  (run `php artisan videocore:sync` once so the shop learns its account), an unknown type or a bad video id;
  `deferred` means the API call failed (the sync will apply it); `failed` means the refresh crashed (see
  the reported exception; the sync will apply it); `pending` means the refresh never ran
  (check the queue worker when `queue.default` is not `sync`).
- **Endpoint disabled in VideoCore.** Fix the cause, reactivate it there, then run
  `php artisan videocore:sync` to catch up: events from the disabled period are not replayed.
