# Rollback

Ordered from the smallest step to the largest. Every step that cannot be proven from the code is marked
**verify on the server**.

## What is not reversible

- A video **deleted** in VideoCore cannot be restored, and neither can its stored files. The package never deletes
  a video by itself; only the "Delete" action on the video page (or the VideoCore panel) does.
- An **archived** video cannot be made playable again (VideoCore contract).
- `videocore:adopt --fix-urls` rewrote stored URLs to the plain form; the old text (for example `&amp;`) is not
  kept. Restore from the database backup taken before the rollout if you need the exact old text. The plain URLs
  work the same.
- Statistics and analytics stay at VideoCore; the shop keeps no copy.

## 1. Turn level 2 off for every video

1. Keep `VIDEOCORE_EMBED_SECRET` set while you do this.
2. Admin, Videos, Library: on each protected video's page, Protection, switch off (switching off always works).
3. To do many at once, in `php artisan tinker`, for each protected video id (the library filter or the mirror
   table `videocore_videos.require_signed_embed = 1` lists them):

   ```php
   app(\Core45\VideoCore\Contracts\VideoCoreApi::class)
       ->updateVideo($videoId, ['embed' => ['require_signed_embed' => false]]);
   ```

   This call was not run against a live server while writing this document: try it on one video first
   (**verify on the server**).
4. `php artisan videocore:sync`, then check that `select count(*) from videocore_videos where
   require_signed_embed = 1 and deleted_at_remote is null` is 0.
5. Only then empty `VIDEOCORE_EMBED_SECRET` and clear the config cache. Removing the secret while a video is still
   protected makes that video unplayable on the shop.

A video is then public to the websites with a rule on it (level 1), as before.

## 2. Disable the package and keep the content

The stored embed URLs are ordinary VideoCore URLs (`https://<host>/embed/<id>`), so the lesson pages keep
working as plain iframes as long as the video has a rule for the shop origin and is not protected (step 1).

This step only disables. The package code stays installed until the end of step 3.

1. Webhooks first (skip when `VIDEOCORE_WEBHOOKS_ENABLED` was never `true`). Delete the shop's endpoint on
   VideoCore's Webhooks page (no package command deletes it; `videocore:webhooks:status` shows it), then set
   `VIDEOCORE_WEBHOOKS_ENABLED=false` and clear the config cache. Order matters: while the endpoint exists and the
   shop no longer answers, VideoCore gets failures (a bare 404 when the receiver is off), retries, and disables
   the endpoint after 15 failed attempts in a row (`docs/webhooks.md`).
2. Do step 1 (level 2 off) if you have not.
3. Stop the sync: remove `VIDEOCORE_URL` and `VIDEOCORE_API_KEY` from `.env` (the scheduled tasks stay silent
   when they are missing; the Connection page then says "not configured") and clear the config cache.
4. **verify on the server**: open a lesson and a public page that embed a video and confirm they still play; check
   the scheduler log shows no `videocore:` errors.

The content columns, the videos at VideoCore and the allowed websites are untouched. To take the code out, go on
to step 3; do not run `composer remove` before step 3.1.

## 3. Remove the package's tables and code

Only after step 2, and only when you will not use the package again. Back up the database first
(**verify on the server**). The tables hold only a copy of VideoCore data, so nothing is lost that VideoCore
does not have. The package is removed once, here, in this order: migrations back first, code second.

1. Run the package migrations back **before** removing the code, so the `down()` methods exist. Always pass
   `--path`: without it `migrate:reset` rolls back every migration of the shop. First look at what would run:
   `php artisan migrate:reset --path=vendor/core45/coreshop-videocore/database/migrations --pretend` (use
   `packages/coreshop-videocore/database/migrations` for a path-repository install). Then run it without
   `--pretend`. On a production environment it asks for confirmation; add `--force` to skip the question.

   What you will see (read from `Illuminate\Database\Migrations\Migrator`, not run on a server): `reset` takes
   every migration recorded in the `migrations` table, newest first, and looks each one up under `--path`.
   The six package migrations are run down and their rows are removed. Every other (host) migration prints
   "Migration not found" and is skipped: it is neither run down nor removed, so those lines are expected, not an
   error. The run drops `videocore_videos`, `videocore_sync_state`, `videocore_webhook_events` and
   `videocore_install_state`, and removes the permissions `videocore_access` and `videocore_manage` with their role
   links through the permission driver that installed them (recorded in `videocore_install_state`, whatever
   `videocore.permissions.driver` says now). With the CoreShop 9 tables only the rows the package created are
   deleted, and never a soft-deleted one; an install made before the record existed (an upgrade from the path
   package) has no record, so its two CoreShop 9 rows are left in place with a log warning: delete them by hand.
   **verify on the server** that
   the path matches the install and that only the six package migrations
   (`2026_11_22_100000_add_videocore_permissions` to
   `2026_11_22_160000_add_claim_columns_to_videocore_webhook_events`) are rolled back.
2. Then `composer remove core45/coreshop-videocore` and, in the host, delete the path repository entry if
   present.
3. If the code is already gone, drop `videocore_videos`, `videocore_sync_state`, `videocore_webhook_events` and
   `videocore_install_state` by hand, delete the two permissions from `permissions` (and their rows in `permission_role`), and delete the
   six package rows from `migrations` (the names of the six files in
   `database/migrations` of the package, all starting with `2026_11_22_1`).

## 4. Roll back the content changes only

Restore the five content columns (`webinar_translations.iframe`, `webinar_part_translations.iframe`,
`webinar_part_element_translations.iframe`, `post_translations.video`, `product_translations.video`) from the
backup taken in the rollout. Rows edited by the shop admin after that backup would be overwritten, so restore
only the affected rows from the dry-run report (`--report`) listing them.
