# Video synchronisation

The shop keeps a local mirror of the account's videos (table `videocore_videos`, written only through
`Mirror\VideoMirror`). `Sync\VideoSynchronizer` keeps it in step with `GET /videos`, following
contract section 14 ("Sync algorithm"). Nothing here stores a poster URL or a signed URL.

## How it works

| Run | What it does |
|-----|--------------|
| Incremental | `GET /videos?updated_since=<watermark minus overlap>`, all pages through `Support\VideoPager`. Items replace the local video and its rules; tombstones mark the row deleted. The watermark moves to the largest server `updated_at` seen, only after the whole pass succeeded. With no watermark yet (first run, or after an account change) the run is a full pass. |
| Full reconciliation | Pages everything. A local, non-deleted row the scan did not return is only a candidate: `GET /videos/{id}` decides. `state: deleted` marks it deleted, `404 video_not_found` removes the row, any other state upserts it. At most `videocore.sync.full_confirm_limit` confirmations per run; the rest are candidates again next run (the report says how many were deferred). |
| Transitional polling | Re-reads, one by one, rows in `validating`, `queued` or `processing` (never `uploading`), the least recently read first, at most `videocore.sync.poll_limit` per run. Makes no request when no row is transitional. |
| `--video=<id>` | Re-reads one video. |

Safety rules:

- The overlap is the contract's 300 seconds; a configured `overlap_seconds` below 300 is raised to 300.
- Rows seen twice are harmless: `VideoMirror` ignores an item older than the stored row. A run that fails
  half way leaves the watermark alone, so the next run covers the same range again (nothing is lost).
  A run that stops on its time budget keeps the watermark of the pages it
  applied: listings are ordered by `(updated_at, id)`, so every unseen row is at or after it, and the next
  run starts 300 s before it. The watermark never moves back. A backlog therefore converges over several
  runs; the only case that cannot advance is more rows than one budget reads inside a single 300 s window.
- `GET /account` is read at the start of every run. A different account id than the mirror holds purges
  the other account's rows (`VideoMirror::purgeOtherAccounts`), forgets the watermark, logs one warning
  and rebuilds with a full pass.
- Not configured, key invalid/revoked/expired, account or key owner suspended, ability missing, server
  unreachable: the run ends before any row is written, the mirror is untouched, the message is printed and
  the last error stored.
- `429`, `503` and maintenance answers stop the run early (a `Retry-After` is reported, never slept on) and
  the next run resumes from the unchanged watermark.
- Every run has a time budget, checked between pages and between confirmations: the admin "Sync now" button
  `videocore.sync.web_budget_seconds` (20), the scheduled and CLI `videocore:sync` (incremental and `--full`)
  and the sync of `videocore:adopt` `videocore.sync.max_seconds` (1500). A run that uses it up stops as
  partial with the failure `time_budget` ("the time budget ran out", exit code 2 on the CLI) and keeps its
  progress as described above. The queued `RunSyncJob` passes no budget.
- One run at a time (cache lock `videocore:sync`); a run that finds it taken reports "skipped". The lock lives
  `max(1800, max_seconds + 300)` seconds (`VideoSynchronizer::lockSeconds()`), so a run within its budget
  cannot outlive it and let a second run start alongside. The lock is
  shared by every kind of run (incremental, full, `--video`, poll), so while the nightly full run works,
  concurrent incremental runs and polls skip by design and catch up on the next tick; nothing is lost.
- A listing that never ends is an error, not a loop: the pager stops with a failed run ("repeated a cursor",
  "empty page with a next cursor" or "went past N pages") when the API repeats a cursor, returns an empty
  page that still offers a next cursor, or exceeds `videocore.sync.max_pages` (default 1000). The watermark
  is untouched. The CLI, `videocore:adopt` and the queued job all run through `VideoSynchronizer`, so all
  of them report that failure.
  The page cap is the setting `videocore.sync.max_pages` (config/videocore.php); every one of these cases is
  recorded as the failure `paging` (`Sync\SyncFailure::Paging`, thrown by `Support\VideoPager` as a
  `VideoCorePagingException`), which the admin sync status shows as "the listing did not make progress".
- A server `updated_at` more than 300 s in the future is clamped to now before it reaches a mirror row or
  the watermark, so one bad timestamp cannot freeze a row or the watermark.
- The API key only travels over https: outside the `local` and `testing` environments a non-https
  `videocore.url` counts as not configured and no request is made.

## State

Table `videocore_sync_state` (one row): account id, watermark, last run, last incremental, last full, last
success, last error (English, no secrets), counts of the last sync. It is a table, not the cache, so a deploy
or `cache:clear` never loses the watermark, and the doctor and the library page read it without a running
scheduler. Read it with `Sync\SyncStateStore::snapshot()`. Polls and single-video reads write only a failure.

Last known account: `known_account_id` and `known_key_fingerprint` (SHA-256 of the configured API key, never
the key) record the account the API last confirmed, written by `CurrentAccount::remember()` and by a sync that
binds the account or succeeds. `CurrentAccount::lastKnown()` (library table, picker, attachment validation,
analytics video list, video page when the API is down) reads the cache first and then this durable value, so a
`cache:clear` or six quiet hours do not empty the offline library. When the configured key's fingerprint differs
(the shop switched keys) or no key is configured, the value counts as unknown and nothing of the old account is
shown until the API confirms the account under the new key; with an unknown account the table and picker are
empty and attachment validation refuses with "run a sync". Mirror rows are never used to guess the account.

## Commands

```
php artisan videocore:sync                  incremental
php artisan videocore:sync --full           full reconciliation
php artisan videocore:sync --video=<id>     one video
php artisan videocore:sync-poll             transitional videos (the scheduler runs this every minute)
```

Exit codes: 0 completed (or skipped because another run is active), 1 could not run, 2 stopped early and
will resume (or `--full` given with `--video`).

## Schedule

Registered automatically (`src/Schedule`), each `withoutOverlapping`, each silent while URL or key are missing:

| Task | When |
|------|------|
| `videocore:sync` | every `videocore.sync.interval_minutes` (default 5; see below) |
| `videocore:sync-poll` | every minute (skipped while webhooks are working, see below) |
| `videocore:sync --full` | daily at `videocore.sync.full_at` (default 03:17) |

When webhooks are enabled (`docs/webhooks.md`) and a video event was accepted in the last ten minutes, the
scheduler skips that minute's poll, because the webhook already re-read the video. With webhooks off, no
event for ten minutes, or only ignored, failed or quota events, the poll runs every minute as before; the
incremental and full syncs are never skipped.

The host must run `php artisan schedule:run` every minute. Each task is `onOneServer()`: with several app
servers on a shared cache store only one fires. The default `file` store supports the atomic add and locks
this needs (it simply behaves as one server), so nothing breaks on a single host; on several hosts use a
shared store (Redis, database).

The interval is read by `SyncSettings::intervalMinutes()`. A cron step only fires evenly when it divides
its field, so the configured value is clamped to 1 to 1440 and then snapped to the nearest allowed value
(a tie goes to the shorter interval): 1, 2, 3, 4, 5, 6, 10, 12, 15, 20, 30 minutes, or 1, 2, 3, 4, 6, 8,
12, 24 hours (60, 120, 180, 240, 360, 480, 720, 1440). Below 60 minutes the cron is `*/N * * * *`; from 60
up it is `0 */H * * *`. So 7 becomes 6, 8 becomes 6, 25 becomes 20, 61 to 89 become 60, 90 becomes 60,
91 to 149 become 120, and 5 hours (300) becomes 240. `SyncSettings::configuredIntervalMinutes()` returns
the unsnapped value and `intervalMinutes()` the one actually scheduled; the doctor's freshness threshold
(three intervals) uses the snapped one.

## Time zones

API timestamps (`remote_updated_at`, `deleted_at_remote`) and the whole `videocore_sync_state` table are UTC
wall-clock values. The mirror's Eloquent `created_at` and `updated_at` follow the application
time zone, as everywhere else in the shop. Nothing compares the two families; always read the API ones as UTC.

## Admin

`POST admin.videocore.sync.run` (permission `videocore_manage`) runs an incremental sync within
`videocore.sync.web_budget_seconds` (default 20), or queues `Sync\RunSyncJob` when `queue.default` is not
`sync` or `null`, then redirects back with a message. Include `videocore::admin.sync.status` on a page to show
the last sync, counts and last error plus a "Sync now" button.

## When the doctor warns

`videocore:doctor` line "Video sync": WARN when the last success is older than three intervals, FAIL when
older than a day or when there never was one, with the last error.

1. Run `php artisan videocore:sync` and read the message.
2. "not configured", "key refused", "suspended": fix the connection page first.
3. "unreachable" or "rate limited": transient; check again later.
4. Nothing was ever synced and no error: is `schedule:run` in the host crontab? Is the migration applied
   (`videocore_sync_state`)?
5. To rebuild from scratch: `php artisan videocore:sync --full`.

## Config keys (defaults when absent)

`videocore.sync.interval_minutes` (5), `overlap_seconds` (300 minimum), `full_at` ('03:17'),
`full_confirm_limit` (200), `poll_limit` (50), `web_budget_seconds` (20), `max_seconds` (1500), `max_pages` (1000).
