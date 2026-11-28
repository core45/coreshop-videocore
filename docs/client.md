# VideoCore API client

The package talks to the VideoCore API v1. The binding contract is `docs/api/v1.md` in the VideoCore
repository (OpenAPI twin: `docs/api/openapi-v1.yaml`; where they differ, `v1.md` wins). This page
describes the client built against it.

## Layers

| Class | Role |
|-------|------|
| `Core45\VideoCore\Contracts\VideoCoreApi` | The interface every feature depends on. One method per operation the shop needs. |
| `Core45\VideoCore\Api\VideoCoreClient` | The real implementation. Bound with `bindIf()` in `VideoCoreServiceProvider::registerDefaultBindings()`, so a host or a test can bind its own. |
| `Core45\VideoCore\Api\Transport` | HTTP: base URL and key from config, bearer header, timeouts, retry rule, error mapping. |
| `Core45\VideoCore\Testing\FakeVideoCoreApi` | In-memory implementation for host tests. |
| `Core45\VideoCore\Data\*`, `Core45\VideoCore\Enums\*` | Immutable results and state enums. |

Analytics is not part of `VideoCoreApi`. A later `VideoCoreAnalyticsApi` interface is added next to
it with its own client and fake, so this interface never changes for it.

Always type-hint `VideoCoreApi`, never `VideoCoreClient`. The binding is not a singleton: the
client reads config on every call, so a changed credential applies at once.

## Operations

| Method | Request | Ability |
|--------|---------|---------|
| `account()` | `GET /account` (cached) | `account:read` |
| `listVideos(state, query, updatedSince, cursor, limit)` | `GET /videos` | `videos:read` |
| `getVideo(id)` | `GET /videos/{id}` | `videos:read` |
| `updateVideo(id, fields)` | `PATCH /videos/{id}` | `videos:write` |
| `deleteVideo(id)` | `DELETE /videos/{id}` | `videos:write` |
| `archiveVideo(id)` | `POST /videos/{id}/archive` | `videos:write` |
| `reprocessVideo(id)` | `POST /videos/{id}/reprocess` (202) | `videos:write` |
| `posterUrl(id)` | `GET /videos/{id}/poster` | `videos:read` |
| `listEmbedRules(id)` | `GET /videos/{id}/embed-rules` | `videos:read` |
| `addEmbedRule(id, origin, pathMode, pathRule)` | `POST /videos/{id}/embed-rules` | `videos:write` |
| `removeEmbedRule(id, ruleId)` | `DELETE /videos/{id}/embed-rules/{ruleId}` (204) | `videos:write` |
| `embedCode(id)` | `GET /videos/{id}/embed` | `videos:read` |
| `createUploadTicket(parentOrigin, title, origins, resumeVideoId)` | `POST /upload-tickets` | `uploads:create` (+ `videos:write` with `origins`) |
| `forgetCache()` | none | none |

Path ids are percent-encoded. `updateVideo` takes the contract's body as an array and sends exactly
the keys present (`description => null` clears it); the server refuses unknown fields and
`embed.enabled` with `422 validation_failed`.

Treat these answers as success after a lost response (contract section 14): `409 already_deleted`
on `deleteVideo`, `409 already_archived` on `archiveVideo`, `404 embed_rule_not_found` on
`removeEmbedRule`. The client does not do this for you: it cannot know whether the call was a retry.

`409 embed_rule_exists` on `addEmbedRule` is **not** success. It only means the origin is present,
with whatever path settings; rules cannot be changed in place. Use `Support\EmbedRuleEnsurer`
(`ensure($videoId, $origin, $pathMode, $pathRule)`): it adds the rule, and on `embed_rule_exists`
reads the stored rule, returns it when `path_mode` and `path_rule` match exactly (the API stores
`path_rule` as sent), and otherwise deletes the rule and adds it again.

## Amended contract rules the client follows

The contract was amended on 2026-11-22 (commit `e4959cf` of the VideoCore repository). What the
client does about it:

- **List items are full videos.** `listVideos()` returns `Video` objects with `embedRules` filled,
  exactly like `getVideo()`. `Video::$embedRules` is a `list<EmbedRule>`, never null. A body without
  `embed_rules` is an `unrecognised_response` error: treating it as an empty list would make a
  mirror delete the video's rules.
- **Cursor rules.** Send a cursor together with the same `state`, `query` and `updatedSince` as the
  first request (leaving one out or adding one gives `422 invalid_cursor`); `limit` may change; a
  cursor is opaque, never decode or build one. `Support\VideoPager::pages(...)` walks all pages
  with the filters resent for you. `updatedSince` is sent as UTC with a `Z` suffix and whole seconds,
  whatever offset or fraction the Carbon value had.
- **Null rules.** `durationSeconds`, `width`, `height` and `sourceBytes` are null until the video
  has been published once (`sourceBytes` is also null after delete and after an abandoned upload);
  the first three are kept afterwards. `durationSeconds` is a float (the API sends a JSON number),
  `sourceBytes` an int. `failureReason` is null unless the state is `failed`.
- **PATCH.** An empty body or an empty `embed` object is refused by the server, so `updateVideo()`
  throws `InvalidArgumentException` before any request. `embed.require_signed_embed: true` answers
  `409 signing_secret_missing` while the account has no signing secret (the API never creates one;
  the owner creates it in the VideoCore panel and copies it to `.env`). Any write to a deleted video
  answers `409 already_deleted` (`updateVideo`, `addEmbedRule`, `removeEmbedRule`, `embedCode`).
- **Poster.** `posterUrl()` returns a new presigned URL on every call; `validUntil` is its exact
  expiry (300 s). It is never cached by the client; never store it either.
- **Tickets.** Refusals come in this order: account suspended, `422 no_current_billing_period`,
  `403 billing_inactive`. The widget's own codes (`ticket_*`, `upload_token_*`, `upload_*`,
  `storage_limit_exceeded`) are constants in `Reason` for the upload modal.
- **Account.** `plan` can be null while a period exists (for example a complimentary period).
- **Abilities.** `Enums\Ability` has a case per contract ability (`embed:sign` and `webhooks:manage` included);
  an unknown one maps to `Unknown`. A key's abilities are fixed when it is created: to get a missing one, create a
  new key with every ability the shop uses plus that one, put it in `VIDEOCORE_API_KEY`, run `videocore:doctor`,
  then revoke the old key.

## Results

All results are `final readonly` value objects built by `fromArray(array $data)` from the contract's
JSON. Integer bytes stay integers, timestamps are `CarbonImmutable` (UTC), unknown fields are ignored.

`Account`, `QuotaCard`, `Video`, `VideoPage` (`items`, `tombstones`, `nextCursor`), `Tombstone`,
`EmbedOptions`, `EmbedRule`, `EmbedCode`, `PosterUrl`, `UploadTicket`.

`VideoPage` splits the `data` rows by `state === 'deleted'`: those rows are tombstones, all others
are full videos with their embed rules.

`PosterUrl::$url` and `UploadTicket::$widgetUrl` are bearer values: `dump()`/`var_dump()` show them
as `[redacted]`, and the constructor parameters are marked `#[SensitiveParameter]`. Never store or
log them.

### Unknown future values

The contract says a response enum is an open set ("a new enum value in a response can arrive in v1").
Every enum (`VideoState`, `EntitlementState`, `PathMode`, `EmbedSizing`, `Ability`) therefore has an
`Unknown` case and a `fromApi(string)` that returns it for a code the client does not know. `Video`
and `Account` also keep the raw code (`stateCode`, `entitlementCode`), so nothing is lost. `Unknown`
is never playable (`VideoState::isPlayable()` is true for `Ready` only). A new field is ignored. The
client never throws because the server is newer. `Unknown` cannot be sent: `listVideos(state: Unknown)`
and `addEmbedRule(pathMode: Unknown)` throw `InvalidArgumentException` before any request.

A body that does not match the contract (a missing required field, a wrong type, an unparsable
date, not JSON) raises `VideoCoreApiException` with the client-side reason `unrecognised_response`
(`Reason::UnrecognisedResponse`, not a contract code).

## Exceptions

All extend `Core45\VideoCore\Exceptions\VideoCoreException`.

| Exception | When |
|-----------|------|
| `VideoCoreNotConfigured` | URL or key missing in config. Raised before any request; `->missing` lists `url` and/or `api_key`. |
| `VideoCoreUnavailable` | No HTTP answer: timeout, DNS, refused connection, TLS. `->causeClass` names the cause. |
| `VideoCoreApiException` | Every non-2xx answer, and 2xx answers that are not a contract body. |

`VideoCoreApiException` carries `status`, `reason` (contract section 13 code, a plain string,
constants in `Core45\VideoCore\Api\Reason`), `getMessage()` (the server's English message), `requestId`
(`X-Request-Id`), `errors` (field path to messages, on `422 validation_failed`), `retryAfterSeconds`,
`actionLabel` and `actionUrl` (the contract's `action` link), and the lower-cased response `headers`.
Branch on `reason`; for a reason you do not know, branch on `status`. Never parse the message.

The API key never appears in an exception message, a log line or a rendered view: the package
writes no log lines, scrubs the key from every message it builds (including server text and the
cause of a connection error), keeps the key out of cache keys, and does not follow redirects, so
the key is never sent to another host.

### Retries

- `GET`: one more attempt after a connection failure, and after a `429` or `503` whose
  `Retry-After` is at most `videocore.retry.max_wait_seconds` (default 2) seconds (the client sleeps
  that long). A longer `Retry-After` is surfaced at once in `retryAfterSeconds`: a web request must
  not sleep for 30 seconds. At most two attempts in total.
- A `GET` answered `503` without `Retry-After` is retried once after 1 second.
- `POST`, `PATCH`, `DELETE`: never retried by the client (writes are never retried).
- A base URL that is not `https://` counts as not configured outside the local and testing environments, so the key never travels in cleartext.
- Other 4xx: never retried. After `401 api_key_revoked`, `api_key_expired` or `api_key_invalid`
  stop calling and show "connection broken" (contract section 14).

## Caching

`account()` is cached for `videocore.cache.account_seconds` seconds (default 60; 0 disables) in the
default cache store, under `videocore:account:<fingerprint>`. The fingerprint is a truncated SHA-256
of the base URL and the API key, so a credential change never serves another account's data and the
key itself is not recoverable from the cache key. The raw JSON is cached, not the object. Failures
are never cached.

Every successful write (`updateVideo`, `deleteVideo`, `archiveVideo`, `reprocessVideo`,
`addEmbedRule`, `removeEmbedRule`, `createUploadTicket`) forgets the entry, because a write can change
the usage figures. `forgetCache()` forgets it on demand; the Connection page's "Check again" and
`videocore:doctor` use it.

## Connection page

`Support\ConnectionStatus::check(VideoCoreApi)` never throws; it maps every failure to a
`ConnectionState` that has its own translated message: connected, billing inactive, not
configured, key invalid (`api_key_missing`, `api_key_invalid`, or any other 401), key revoked, key
expired, account suspended, key owner suspended or removed, ability missing, rate limited,
maintenance, usage unavailable, unreachable and a generic unexpected error (HTTP status, reason and
request id). The link the API sends with an error is shown only when it points at the configured
VideoCore host. "Check again" is a `POST` guarded by `videocore_manage`.

## `videocore:doctor`

`php artisan videocore:doctor` prints one line per check, `OK`, `WARN`, `FAIL` or `SKIP`, and exits
1 when any check is `FAIL`. `SKIP` means a prerequisite already failed (for example the server is
unreachable), so the root cause is reported once. The doctor ignores the account cache and makes one
real `GET /account` through the `Transport` (never through a bound fake).

| Check | OK | WARN | FAIL |
|-------|----|------|------|
| Configuration | URL and key set | | either missing |
| URL uses https | https | | any other scheme |
| Server reachable | any HTTP answer | | no answer |
| API key accepted | `200` | `429` or `503` (inconclusive) | any other error, with reason and request id |
| API key abilities | all five of `account:read`, `videos:read`, `videos:write`, `uploads:create`, `analytics:read` | one missing | |
| Clock difference | at most 30 s | 31 to 120 s | above 120 s (signed embeds live 300 s) |
| Shop origins | canonical https origins | | not https, has a path, spells `:443`, uppercase, none |
| Embed signing secret | set, or "level 1 only" | | |

The ability list comes from `api_key.abilities` in `GET /account`. The clock check compares this
server's clock with the `Date` response header.

Add a check by implementing `Core45\VideoCore\Doctor\Check` and tagging it:

```php
$this->app->tag([RequestOriginCheck::class], 'videocore.doctor.checks');
```

## Server-side signing

`signEmbed($videoId, $origin, $visitorIp = null, $lifetimeSeconds = null)` calls
`POST /videos/{videoId}/signed-embed` (ability `embed:sign`) and returns a `SignedEmbedUrl`, a bearer value that is
never stored, cached or logged. `Embed\EmbedSigning` chooses between it and the local `EmbedSigner`. See
[server-side-signing.md](server-side-signing.md).

## Testing with the fake

```php
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;

$fake = new FakeVideoCoreApi;
app()->instance(VideoCoreApi::class, $fake);

$video = $fake->seedVideo(['title' => 'Lesson 1', 'state' => 'failed']);
$fake->seedAccount(['entitlement' => ['state' => 'billing_inactive'], 'uploads_allowed' => false]);

$fake->failNextWithReason(Reason::ApiKeyRevoked);   // the next call throws it
$fake->failNextAsUnavailable();                     // then the one after: VideoCoreUnavailable

// ... exercise the code under test ...

$fake->assertCalled('archiveVideo', 1);
$fake->assertNotCalled('deleteVideo');
$fake->calls('getVideo');   // [['method' => 'getVideo', 'arguments' => ['videoId' => '...']]]
```

Seeding: `withSigningSecret()` (without it `require_signed_embed: true` answers
`409 signing_secret_missing`), `seedAccount(overrides)` (shallow merge over the contract example, `null` for `plan`, `period`,
`storage`, `transfer` models `no_current_period`), `seedVideo(attributes)`, `seedRule(...)`,
`video(id)`, `videos()`. Failures: `failNextWith(exception)`, `failNextWithReason(reason, ...)`,
`failNextAsUnavailable()`, `failNextAsNotConfigured()`; one failure is consumed per call, in order.
The `forgetCache()` call is recorded but never consumes a failure.

Rules it enforces, with the reason codes and statuses of contract section 13:

- Every call first consumes a queued failure, then checks the key's abilities (`403 ability_missing`).
- Unknown or non-canonical video id: `404 video_not_found`. A deleted video still resolves.
- `listVideos`: items are full videos with `embed_rules` ordered by origin; ascending `(updated_at, id)`; `updated_since` is inclusive; deleted videos are
  omitted, except that `updated_since` without `state` and `q` lists them as tombstones; `state=deleted`,
  a `q` outside 1 to 100 characters or a `limit` outside 1 to 100 give `422 validation_failed`;
  an opaque cursor that is garbled, or was made with other filters (one omitted or added counts), gives
  `422 invalid_cursor`.
- `updateVideo`: all or nothing; unknown fields, `embed.enabled`, a null or blank title, an empty
  body, an empty `embed` object and out-of-range embed values give `422 validation_failed` with the
  field in `errors`; a deleted video gives `409 already_deleted`; `require_signed_embed: true` gives
  `409 signing_secret_missing` unless `withSigningSecret()` was called.
- Output rules: `failure_reason` only in state `failed`; a video seeded in `uploading` or
  `validating` has null duration and dimensions; `deleteVideo` nulls `source_bytes` and keeps the
  rest.
- `archiveVideo`: `409 already_archived`, `409 already_deleted`. `deleteVideo`: `409 already_deleted`.
  `reprocessVideo`: `409 video_not_failed` (any state but `failed`), `409 no_source`, otherwise the
  video is `queued` with its failure reason cleared.
- `posterUrl`: a different URL on every call, `valid_until` exactly 300 s ahead; `404 poster_not_available`
  without a poster or for a deleted video.
- Embed rules: origins are normalised (https only, lowercase, default port and trailing slash
  removed); a path, query, fragment, user info, wildcard or non-https origin gives
  `422 invalid_origin`; a duplicate gives `409 embed_rule_exists`; a bad path rule gives
  `422 validation_failed`; removing an unknown rule gives `404 embed_rule_not_found`; every rule
  change moves the video's `updated_at`; a deleted video gives `409 already_deleted` for writes.
- `createUploadTicket`: `422 no_current_billing_period` when the seeded entitlement is
  `no_current_period` (checked first), `403 billing_inactive` when it is `billing_inactive`;
  `403 ability_missing` for `origins` without `videos:write`; `404 video_not_found` and
  `409 upload_not_resumable` for a resume of a missing video or of one not in state `uploading`;
  `422 invalid_origin` and `422 validation_failed` for bad input; `409 too_many_open_tickets` after 10
  tickets (`releaseTickets()` resets the counter).

What it does not model: usage accounting (storage and transfer never change), the exact embed HTML,
rate limits (queue a failure instead) and the account cache (the real
client caches, the fake does not). Timestamps come from `CarbonImmutable::now()`: freeze time with
`CarbonImmutable::setTestNow('2026-11-22T10:00:00Z')` (give a `Z` suffix, otherwise the string is
read in the application time zone).

To test the real client, use `Http::fake()` and `Http::preventStrayRequests()`; see
`tests/Feature/VideoCore/VideoCoreClient*Test.php` in the host for request-shape assertions, and
`tests/Feature/VideoCore/fixtures/*.json` for the contract's example bodies.
