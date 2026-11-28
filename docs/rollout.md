# Rollout: putting a shop on the VideoCore package

An operator's procedure, in order. Every step that cannot be proven from the package code is marked
**verify on the server**: do it and look at the result, do not assume it.

Terms: **level 1** = a video plays only on the websites you allow (embed rules). **Level 2** = the video also
requires a signed embed, so it plays only where the shop signs the URL for a logged-in customer who owns the
lesson (needs `VIDEOCORE_EMBED_SECRET`). Rolling back: `docs/rollback.md`.

## 1. On the VideoCore side

1. An account for the shop exists and its subscription is active (**verify on the server**: the Connection page
   shows the account and "active" in step 4).
2. Create an API key for the shop. Abilities the package uses: `account:read`, `videos:read` (sync, library),
   `videos:write` (video page, embed rules, `videocore:adopt --add-rules`), `uploads:create` (upload modal),
   `analytics:read` (analytics). Without one of them the matching screen reports the missing ability and
   `videocore:doctor` shows it under "API key abilities". Add `embed:sign` only if lessons will be signed by
   VideoCore (`VIDEOCORE_SIGN_MODE=server`) and `webhooks:manage` only if you will use the webhook commands
   (`docs/webhook-commands.md`); nothing else. Choose them now: a key's abilities cannot be changed after it is
   created. To add one later, create a new key with all of them, put it in `VIDEOCORE_API_KEY`, run
   `php artisan videocore:doctor`, then revoke the old key.
3. Level 2 only: create the embed signing secret in the VideoCore panel. Skip this for level 1.
4. Decide the shop origins: every public address the shop is reached on, as `https://host` with no path
   (for example `https://shop.example` and `https://www.shop.example`). A video plays only on origins that have a
   rule on it.

## 2. Environment

Set in the shop's `.env` (never commit it):

| Key | Value |
|-----|-------|
| `VIDEOCORE_URL` | `https://` address of the VideoCore platform (https only) |
| `VIDEOCORE_API_KEY` | the key from step 1.2 |
| `VIDEOCORE_ORIGINS` | the origins from step 1.4, comma separated; empty means the origin of `APP_URL` |
| `VIDEOCORE_EMBED_SECRET` | level 2 only; leave empty for level 1 |
| `VIDEOCORE_SIGN_MODE` | optional, default `auto` (sign locally when `VIDEOCORE_EMBED_SECRET` is set); `local`, or `server` (VideoCore signs; needs `embed:sign`, step 1.2) |
| `VIDEOCORE_TIMEOUT` | optional, seconds per API call, default `10` |
| `VIDEOCORE_CONNECT_TIMEOUT` | optional, connect timeout in seconds, default `3` |
| `VIDEOCORE_WEBHOOKS_ENABLED` | optional, `false` by default; `true` only with a webhook secret (`docs/webhooks.md`) |
| `VIDEOCORE_WEBHOOK_SECRET` | webhooks only: the endpoint's signing secret (`vcwh_...`) |
| `VIDEOCORE_WEBHOOK_PREVIOUS_SECRET` | webhooks only, during a secret rotation; empty otherwise |
| `VIDEOCORE_WEBHOOKS_PATH` | optional receiver path, default `videocore/webhook` |

`.env.example` lists every key above except `VIDEOCORE_SIGN_MODE`, `VIDEOCORE_TIMEOUT` and
`VIDEOCORE_CONNECT_TIMEOUT`, which are optional and fall back to their defaults.

`php artisan config:clear` afterwards if the shop caches its configuration (**verify on the server**: whether
config caching is on).

While `VIDEOCORE_URL` is empty the shop still accepts pasted `https://app.videocore.example/embed/<id>` links
(the host's `videos:replace-vimeo` flow relies on it), but checks nothing else: not the account, not the state,
not protection. So setting `VIDEOCORE_URL` for the first time, or changing it, makes the `videocore:adopt --dry-run` of step 6B.1
**required** before go-live (recommended default - revisit).

## 3. Install and migrate

1. `composer require core45/coreshop-videocore` (or `composer update core45/coreshop-videocore` when the path
   repository is already in `composer.json`, see `README.md`). The provider is auto-discovered.
2. Take a database backup. **verify on the server**: the backup exists.
3. `php artisan migrate`. It runs the six package migrations, which create the tables `videocore_videos`,
   `videocore_sync_state` and `videocore_webhook_events` (two of the six add columns to the last two), the small
   `videocore_install_state` table (which permission driver installed what, read on rollback) and the
   permissions `videocore_access` and `videocore_manage` (granted to every role that holds `setting_access`).
   A shop that is seeded after migrating (`php artisan db:seed`: the host's `PermissionsTableSeeder` and
   `PermissionRoleTableSeeder` empty and refill the permission tables) loses both permissions: run
   `php artisan videocore:permissions` afterwards (safe to repeat; `videocore:doctor` fails "Admin permissions"
   until it is done).
4. On the admin roles screen grant `videocore_access` (view) and `videocore_manage` (change) to any other role
   that should use the Videos menu.

## 4. Check the connection

1. `php artisan videocore:doctor` (first run, before the first sync). The command exits 1 on any FAIL. Expect
   exactly these FAIL lines and no others:
   - "Video sync": "no successful sync yet". Step 5 fixes it.
   - "Admin permissions", only on a shop that was seeded after migrating (step 3.3). Run
     `php artisan videocore:permissions` and the line turns OK.

   Any other FAIL is a real problem (for example "Configuration", "URL uses https", "Server reachable",
   "API key accepted", "Shop origins", or "Embed signing secret" when `VIDEOCORE_SIGN_MODE=local` has no
   secret). Fix it before going on.
2. Open Admin, Videos, Connection: it shows the account, plan and storage and transfer.
3. WARN lines are not errors, but read each one:
   - "Clock difference": the shop clock differs from VideoCore's by more than 30 seconds (above 120 seconds it
     is a FAIL). Level 2 needs the clock within seconds, see section 9.
   - "API key abilities": the key lacks an ability the shop uses (step 1.2). A key cannot be changed: create a
     new one.
   - "Webhooks": webhooks are enabled and no event has arrived yet (expected right after switching them on;
     see `docs/webhook-commands.md`).
   - "Protected videos": some videos require a signed embed but the shop cannot sign (no secret and
     `VIDEOCORE_SIGN_MODE` is not `server`).

## 5. First sync

1. `php artisan videocore:sync` (the very first run reads everything). Expect "Sync (full) completed".
2. Admin, Videos, Library lists the videos. **verify on the server**: the count matches the VideoCore panel.
3. `php artisan videocore:doctor` again (second run). Now expect no FAIL: "Video sync" is OK. Only the WARN
   lines of step 4.3 may remain. Fix every FAIL before going on.

## 6. Adopt the existing content

Two commands, in this order. They solve different problems and neither replaces the other:

- **6A. `videos:replace-vimeo`** (host command, `app/Console/Commands/ReplaceVimeoVideosCommand.php`,
   runbook `docs/videocore-migration.md` in the host) switches stored **Vimeo** URLs to VideoCore
   URLs from the Vimeo id to VideoCore id map, with a backup and `--rollback`. Run it after the first
   sync (step 5): it builds each URL on `VIDEOCORE_URL`, checks it through the package exactly like an
   MCP write (a video missing from the mirror, not playable, or protected in public content is
   refused and left unchanged), and then adds the missing embed rules and refreshes "used in".
   Run `--dry-run` first. Skip it when the shop holds no Vimeo URLs.
- **6B. `videocore:adopt`** (below, steps 6B.1 to 6B.4) takes the **VideoCore** URLs now stored under management: report,
   canonical form, missing rules. Run it after the replace, and again after any rollback.

The shop already holds pasted VideoCore, Vimeo and YouTube URLs. The command reports first and changes nothing
unless you ask.

6B.1. **Required** (recommended default - revisit): `php artisan videocore:adopt --dry-run --report=storage/app/videocore-adopt.csv`.
   This is the re-check of every value stored while `VIDEOCORE_URL` was empty, so run it every time
   `VIDEOCORE_URL` is set or changed, and do not go live (section 8) until it exits 0. It runs an incremental
   sync, then lists: every reference (content, language, lesson or public, stored URL), each video's state
   (ready, not ready yet, failed, archived, deleted, unknown to this account), videos used in both lessons and
   public pages, and these error sections: protected videos on public pages, videos unknown to this account
   (another account or a mistyped id), and embed links on another host than `VIDEOCORE_URL` (VideoCore-shaped
   links the package neither checks nor rewrites), and links on the `VIDEOCORE_URL` host that are not a valid
   embed address (a port, login details, an upper-case id, a trailing slash, a path before `/embed/`; shown
   without `vc_` parameters, never rewritten by `--fix-urls`). It also lists Vimeo and YouTube URLs still in use
   (information only), URLs not in canonical form and videos without a rule for a shop origin. The exit code is
   0 when nothing is an error, 1 when an error section is not empty or a video cannot play, 2 when the command
   could not run. The report refuses to overwrite a file unless `--force`; use `.json` for JSON.
6B.2. Fix what it calls an error by hand in the shop admin (replace the URL or restore the video). Unknown
   videos are another account's id or a typo.
6B.3. `php artisan videocore:adopt --fix-urls --add-rules`. `--fix-urls` rewrites stored VideoCore URLs to the plain
   form (no `&amp;`, no `vc_` parameters), one content row at a time through the models; a URL of another host is
   never touched. `--add-rules` adds a rule for each missing shop origin only; it never replaces or widens a
   rule. Both are safe to repeat. The command never switches protection on or off and never deletes. The free
   lesson page URL lives in configuration: edit it there by hand.
6B.4. Run the dry run again. Expect no non-canonical URLs and no missing rules.

## 7. Scheduler

The package registers its own tasks (sync every `videocore.sync.interval_minutes` minutes, the poll of videos in
processing every minute (skipped while webhooks are delivering video events without failures, see
`docs/webhooks.md`), a full reconciliation daily at `videocore.sync.full_at`). They run only when the
shop's scheduler runs: the host needs the crontab line
`* * * * * cd /path/to/shop && php artisan schedule:run >> /dev/null 2>&1`. **verify on the server**: that line
exists for the user the shop runs as, and `videocore:doctor` shows "Video sync" OK a few minutes later.

## 8. Checks after go-live

Go live only after the required `videocore:adopt --dry-run` of step 6B.1 exits 0.

1. A lesson plays on the shop, as a customer who owns it (**verify on the server**, in a real browser).
2. The same embed URL does not play on another site: put the video's embed code on a page of a website that is
   not in `VIDEOCORE_ORIGINS` and confirm the player refuses it (**verify on the server**).
3. Upload works: Library, Upload video, a small file; the video goes through processing to ready and the library
   redirects to its page (**verify on the server**).
4. Library and Analytics open without an error message.

## 9. Level 2 (signed embeds), only when wanted

Extra steps, after everything above works at level 1:

1. Set `VIDEOCORE_EMBED_SECRET` to the secret from step 1.3 and clear the config cache. `videocore:doctor` line
   "Embed signing secret" must be OK.
2. The clock of the shop server must be correct (use time sync, for example chrony or systemd-timesyncd);
   signatures last about five minutes. The doctor's "Clock difference" must not warn (**verify on the server**).
3. Switch protection on one video at a time on its page ("Protection"). The page refuses a video that public
   content (products, posts, the free lesson page) still uses: split lessons and public pages onto their own
   videos first (the adopt report lists them).
4. Check a protected lesson plays for its owner and that its bare embed URL, pasted into a browser or another
   site, does not play (**verify on the server**).

Warnings for level 2:

- **A protected video stops playing everywhere it is embedded without a signature**: any page that still holds
  its plain URL (an old email, a copied embed code, a page of another tool) shows an error. Switch protection on
  only after the lesson pages are served by the package.
- **Never put a full-page cache in front of lesson pages.** A signed URL is made per visit and expires; a cached
  page would hand every visitor someone else's expired signature. This also covers a CDN or proxy "cache
  everything" rule (**verify on the server**: web server and CDN configuration).
- The signing secret lives only in the environment of the server; never in content, logs or a browser.
- Do not remove `VIDEOCORE_EMBED_SECRET` while any video is still protected: the shop could no longer sign for it
  (see `docs/rollback.md`).
