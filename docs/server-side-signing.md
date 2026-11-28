# Server-side embed signing

Protected lesson videos (level 2) need a signed embed URL. The shop can sign locally with the account signing
secret (`vcsk_...`), or ask VideoCore to sign with `POST /api/v1/videos/{videoId}/signed-embed`, so the shop
holds no secret. In both cases the shop first decides who may watch (the host access rule), then signs.

## Modes

Config `videocore.sign.mode`, env `VIDEOCORE_SIGN_MODE`:

| Mode | Behaviour |
|------|-----------|
| `auto` (default) | Sign locally when `VIDEOCORE_EMBED_SECRET` is set. Without a secret signing is off: the lesson page stays on level 1 and the sign endpoint answers `409 signing_disabled` without calling VideoCore. |
| `local` | Always sign locally. Without a secret the sign endpoint answers `signing_disabled`. |
| `server` | Always ask VideoCore. A local secret, if any, is ignored. |

An unknown value counts as `auto`. The lesson page offers level 2 when a secret is set or the mode is `server`,
and the sign endpoint follows the page exactly: when the page does not offer signing, the endpoint answers
`409 signing_disabled` before any API call. So `auto` without a secret stays on level 1 (plain iframe), and a shop
that never asked for signing never calls the API to sign. That matters because VideoCore creates the account's
signing secret on the first successful server signature.

## When to pick which

- Already have a secret and want nothing to change: leave the default.
- Want the secret out of the shop: set `VIDEOCORE_SIGN_MODE=server` (only an explicit `server` signs through the API),
  remove `VIDEOCORE_EMBED_SECRET`, and use an API key that has `embed:sign`. An existing key's abilities cannot be changed. In VideoCore (owner panel, **API keys**) create a **new** key with every ability the shop uses plus the missing one, put it in `VIDEOCORE_API_KEY`, check it with `php artisan videocore:doctor`, then revoke the old key. The abilities the
  shop uses are `account:read`, `videos:read`, `videos:write`, `uploads:create` and `analytics:read`
  (`webhooks:manage` too when the webhook commands are used). VideoCore creates the account secret on first use.
- Want to be sure nothing leaves the shop to sign: `local`.

## What stays the same

The 300 second lifetime, the renewal behaviour, the host access rule, the per-customer rate limit, the origin check
(`videocore.origins`) and the optional address binding (`sign.bind_ip`; the viewer address is sent to the server
only when it is on). A signed URL is never cached, stored or logged. There is never a silent fallback from one
mode to the other.

## Failures in server mode

The sign endpoint answers its usual JSON `{code}` plus a translated `message` (`videocore::player.sign_*`):

| Cause | HTTP | code |
|-------|------|------|
| API unreachable, signing unavailable, embedding disabled, other errors | 503 | `unavailable` |
| VideoCore answered `429 rate_limited` (its `Retry-After` is passed through) | 429 | `throttled` |
| The shop-wide cap `sign.server_per_minute` is reached (no API call; `Retry-After` until the minute resets) | 429 | `throttled` |
| `signing_secret_missing` | 409 | `signing_disabled` |
| `origin_not_allowed` | 403 | `origin_not_allowed` |
| Key lacks `embed:sign` | 503 | `signing_key_forbidden` |

Only the reason and status are logged. `videocore:doctor` checks the ability (FAIL in `server` mode without it),
the secret (not needed in `server`; FAIL in `local` without one) and the origins. In `auto` mode with no secret the
lesson page renders a plain iframe, so a mirrored video with `require_signed_embed` cannot play for customers; the
doctor warns with the number of such videos ("Protected videos") and tells you to set a secret or
`VIDEOCORE_SIGN_MODE=server` (with `embed:sign` on the key).

## Rate limits, and why a busy shop should sign locally

In `server` mode every signature is one `POST /videos/{id}/signed-embed` on the shop's API key. VideoCore allows
**120 of those per minute per key**, and **300 calls per minute per key in all** (sync, admin pages, uploads,
webhook refreshes and signing together). A lesson page with several videos needs one signature per video started,
plus one per renewal. Two limits protect the key:

| Limit | Config | Default | Applies to |
|-------|--------|---------|------------|
| Per customer | `sign.per_minute` | 60 | Every sign request of one customer, refused ones included, in every mode. |
| Shop-wide | `sign.server_per_minute` | 100 | Only signatures VideoCore makes (`server` mode), counted after the access check, just before the API call. |

The shop-wide cap sits below VideoCore's 120, so a burst of lesson views answers `429 throttled` in the shop
instead of using up the key, and the sync and the admin pages keep working. A customer without access to the lesson
never reaches the shop-wide counter, so cannot spend it. The counter lives in the default cache store: several web
hosts share it only when they share that store (Redis, database), otherwise each host has its own 100.

**A busy shop should sign locally** (`auto` or `local` with `VIDEOCORE_EMBED_SECRET` set). Local signing makes no
API call, so neither VideoCore's limits nor the shop-wide cap apply; only the per-customer limit does.

### What a viewer sees when a limit is hit

The lesson script (`resources/views/player/player.cjs`) treats a `throttled` answer (HTTP 429 or the `throttled` code)
the same way for both limits and retries it by itself:

- **Wait:** the `Retry-After` seconds when the header is a small positive integer (anything else is ignored), else
  2 s, plus up to 250 ms of random jitter so several players on one page do not retry together; never more than
  10 s per wait. At most 3 attempts in total. A network error or a 5xx is retried once after about 0.5 s. Any other
  error (no access, signing disabled, not found, another 4xx) is not retried.
- **Pressing play:** the retries are silent (the button keeps its loading state). Only when they are used up does the
  box show "Too many attempts. Please wait a minute and try again." (`videocore::player.throttled`) and the play
  button works again.
- **Renewal while watching** (the player asks for a new signature, contract section 11): the VideoCore player waits
  10 s for the answer (`RENEWAL_TIMEOUT_MS` in its `player-renewal.js`), so the whole retry sequence is limited to
  8.5 s and stops early when the next wait would not fit. Only when the retries are exhausted, or the error is not
  retryable, does the script post the contract's `declined: true` answer (terminal for that player: it shows its
  error overlay and does not ask again) and show the notice; the viewer then reloads the page. A session already
  playing is not interrupted until it next needs a signature.

## Address binding trade-off

With `sign.bind_ip` off (default) a signature is a bearer value for 300 seconds, so a paying customer could relay
it. On stops that, but breaks playback when the visitor's address differs between the shop and VideoCore (IPv4
versus IPv6, mobile networks, some proxies).
