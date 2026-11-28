# Webhook commands

Three Artisan commands register this shop's webhook receiver at VideoCore and check that it works. They use
the API key of the shop (`VIDEOCORE_API_KEY`) and the webhook-endpoint routes of the VideoCore API
(`docs/api/v1-webhook-endpoints.md` in the VideoCore repository, the binding contract). The receiver itself
is described in `docs/webhooks.md`.

None of them writes the `.env` file, and none logs or stores a signing secret. API failures end as one plain
sentence, never a stack trace. Text that comes from the API (addresses, codes) is printed escaped.

## Before you start

- **The key needs `webhooks:manage`.** No other ability grants the webhook routes, and `webhooks:manage` grants
  nothing else. The shop has one key (`VIDEOCORE_API_KEY`) and it also serves the storefront, so the key needs
  `webhooks:manage` **in addition to** the abilities the shop already uses (`account:read`, `videos:read`,
  `videos:write`, `uploads:create`, `analytics:read`, and `embed:sign` when `sign.mode` is `server`). A key's
  abilities cannot be changed after it is created, so when the current key lacks `webhooks:manage`: in VideoCore
  (owner panel, **API keys**) create a **new** key with all of these abilities plus `webhooks:manage`, put it in
  `VIDEOCORE_API_KEY`, check it with `php artisan videocore:doctor`, then revoke the old key. The ability lets the
  key read the receiver address and mint new signing secrets, so treat the key accordingly.
- **`APP_URL` is the public https address of the shop.** The receiver address is `APP_URL` plus the path of the
  receiver route `videocore.webhooks.receive` (`videocore/webhook` unless `VIDEOCORE_WEBHOOKS_PATH` says
  otherwise). VideoCore delivers to https on port 443 only, to a host that resolves from the internet.
- The package migrations are run (the test command reads the `videocore_webhook_events` table).

## `php artisan videocore:webhooks:register`

Registers the receiver address and subscribes it to every subscribable event: `video.ready`, `video.failed`,
`video.archived`, `video.deleted`, `quota.threshold_reached` and `quota.capacity_restored`. `webhook.test` is
never subscribed; VideoCore sends it only on request.

What it does, in order:

1. Computes the address. Refuses (exit code 1, no request) when the receiver route is unknown, when `APP_URL`
   is empty, or when the address is not https outside the `local` and `testing` environments.
2. Reads the key's abilities from `GET /account`. Without `webhooks:manage` it says so and how to fix it.
3. Lists the account's endpoints. If one already has this address, it **does nothing and says so** (exit 0),
   unless you pass `--rotate`. It never creates a duplicate.
4. Otherwise creates the endpoint and prints the signing secret **once**, with the lines to add to `.env`:

   ```
   VIDEOCORE_WEBHOOKS_ENABLED=true
   VIDEOCORE_WEBHOOK_SECRET=vcwh_...
   ```

VideoCore keeps the secret encrypted and cannot show it again. If you lose it, rotate it (below).

### `--rotate`

`php artisan videocore:webhooks:register --rotate` replaces the signing secret of the endpoint that already has
this address. It refuses when there is no such endpoint.

**VideoCore stops signing with the old secret at once.** There is no overlap window: from the moment the command
succeeds, every attempt (retries of older events included) is signed with the new secret, so the receiver
rejects deliveries until `.env` is updated. VideoCore retries them on its normal schedule.

## `php artisan videocore:webhooks:status`

Read-only. Prints the receiver's state here (enabled or not, secret set or not, never the secret), then a table
of the account's endpoints: address (this shop's is marked), subscribed events (`all` when every subscribable
event), state (`active`, or `disabled: <reason>`), last success and failures in a row. Below it, the latest 10
deliveries to this shop's endpoint: time, event, status, attempts, HTTP status and error class.

"Last success" is read from the newest page of each endpoint's delivery log, because the endpoint itself carries
no such field. An endpoint whose last success is older than that page shows `none recently`; `unknown` means the
log could not be read.

Disabled reasons VideoCore reports: `consecutive_failures` (too many failed attempts in a row), `url_refused`
(the address stopped passing the URL rules) and `secret_unreadable` (VideoCore could not read the stored secret:
rotate it with `register --rotate`, update `VIDEOCORE_WEBHOOK_SECRET` in `.env`, then reactivate the endpoint in VideoCore; `register --rotate` does not reactivate it).

## `php artisan videocore:webhooks:test`

Confirms the account (`GET /account`) so the receiver knows which account's events to accept, asks VideoCore to
send a `webhook.test` event to this shop's endpoint only, then polls the receiver's event table
once a second, for up to 20 seconds, until that exact event is stored as accepted. Prints `Success` (exit 0) or,
after the wait, a hint (exit 1) built from the delivery log:

| What VideoCore saw | Meaning and fix |
|--------------------|-----------------|
| The receiver answered `401` | The signature did not verify: `VIDEOCORE_WEBHOOK_SECRET` is not the current secret. Run `register --rotate` and update `.env`. |
| The receiver answered `404` | The receiver is off or has no secret: set `VIDEOCORE_WEBHOOKS_ENABLED=true` and `VIDEOCORE_WEBHOOK_SECRET`; rebuild a cached config. |
| Any other HTTP status | Check the shop's error log. |
| `connect_timeout`, `timeout` | The shop is not reachable fast enough from the internet. |
| `tls_error`, `connection_error` | Certificate, firewall or port 443. |
| `dns_error` | The shop host name did not resolve at that moment; check the DNS records of the shop domain. |
| `internal_error`, `worker_lost` | The attempt failed inside VideoCore (or its worker stopped); VideoCore retries by itself, look again in a few minutes. |
| `secret_unreadable` | VideoCore could not read the signing secret and disabled the endpoint: `register --rotate`, update `.env`, reactivate in VideoCore. |
| Not tried yet, or no delivery yet | VideoCore's queue is busy; look again with `status` in a minute. |
| The event arrived but was recorded as `ignored` | The receiver did not recognise the account. Run `php artisan videocore:sync`, then test again. |

It refuses without sending when this shop is not registered or the endpoint is disabled, and a `429
webhook_action_rate_limited` (testing or reactivating too often) is reported with the time to wait from the
`Retry-After` header.

## First setup, step by step

1. Make sure `VIDEOCORE_API_KEY` is a key with `webhooks:manage` and every other ability the shop uses. If it is
   not, create a new key with all of them in VideoCore (abilities cannot be added to an existing key), put it in
   `VIDEOCORE_API_KEY`, run `php artisan videocore:doctor`, then revoke the old key (see Before you start).
2. Check `APP_URL` is the public https address of the shop.
3. `php artisan videocore:webhooks:register`
4. Copy the two printed lines into `.env`. Rebuild the config cache if the shop uses one
   (`php artisan config:cache`).
5. `php artisan videocore:webhooks:test` and expect `Success`.
6. `php artisan videocore:doctor`: the Webhooks line is always printed once webhooks are enabled. It is WARN
   "no event received yet" until the first event is accepted (the test event of step 5 counts), then OK.

## Rotating the secret

1. `php artisan videocore:webhooks:register --rotate`. The old secret no longer signs.
2. In `.env`, copy the current `VIDEOCORE_WEBHOOK_SECRET` value to `VIDEOCORE_WEBHOOK_PREVIOUS_SECRET`, and set
   `VIDEOCORE_WEBHOOK_SECRET` to the new value. Rebuild a cached config.
3. `php artisan videocore:webhooks:test`.
4. When the test passes and no delivery is failing, remove `VIDEOCORE_WEBHOOK_PREVIOUS_SECRET`.

Do steps 1 and 2 in one sitting; deliveries made in between are rejected and retried.

## Troubleshooting

| Message or symptom | Cause and fix |
|--------------------|---------------|
| "The API key lacks the webhooks:manage ability" | Create a new key with every ability the shop uses plus `webhooks:manage`; an existing key cannot be changed (see Before you start). |
| "The receiver address ... is not https" | Set `APP_URL` to the https address. |
| "The receiver route (videocore.webhooks.receive) is not registered" | The package routes are not loaded; check the service provider is discovered. |
| "VideoCore refused the receiver address: ... not a public address" | The host is localhost, a private network or a reserved range. VideoCore refuses it; use a public host name. |
| "The account already has the maximum number of webhook endpoints" | Delete an unused endpoint in VideoCore. |
| `status` shows `disabled` | Fix the cause, reactivate the endpoint in VideoCore, then `test`. Events from the disabled period are not replayed; the scheduled sync catches up. |
| `register` says already registered but nothing arrives | `.env` lacks `VIDEOCORE_WEBHOOKS_ENABLED=true` or the secret; or the secret was lost: `--rotate`. |
