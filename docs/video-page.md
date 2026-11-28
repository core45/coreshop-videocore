# Video detail page

The admin page for one video: `admin.videocore.library.show`, `GET admin/videocore/videos/{video}`
(permission `videocore_access`). `{video}` is a canonical (lower-case) VideoCore video id; any other
value is not matched by the route and ends in the host's normal 404, like an id the API does not know.

## Where things are

| Piece | File |
|-------|------|
| Routes | `routes/admin/videos.php` (`library.show`, `videos.status`, `videos.details`, `videos.player`, `videos.rules.*`, `videos.protection`, `videos.reprocess`, `videos.archive`, `videos.destroy`) |
| Controllers | `src/Http/Controllers/Admin/Video{Show,Details,Rules,Protection,Actions}Controller.php` |
| Services | `src/Videos/` (`VideoWorkspace`, `VideoSnapshot`, `LoadedVideo`, `ApiMessages`, `UsedInReferences`, `ManagesVideoPage`) |
| Views | `resources/views/admin/videos/show.blade.php`, `partials/header.blade.php`, `partials/forms.blade.php` |
| Language | `resources/lang/{en,pl}/videos.php` |
| Tests | `tests/Feature/VideoCore/Videos/VideoDetailPageTest.php` |

## Reading a video

`VideoWorkspace::load()` reads the video live (`getVideo`) and applies the answer to the mirror
(`VideoMirror::applyItem`). If the API cannot answer (unreachable, not configured, key rejected, any
other error) it falls back to the mirror row and the page says "showing saved data". The mirror keeps no
description and no player options, so the saved view is read-only: no form is shown, because a form would
be pre-filled with values nobody has read. With no mirror row either, the user is sent back to the library
with the translated error. A `404 video_not_found` drops the stale mirror row and answers 404. A deleted
video renders read-only with its used-in list and analytics.

## Sections

Every section is its own small form with its own route, `videocore_manage`, CSRF, and a redirect back to
the page (anchor of the section) with `videocore_status` or `videocore_error`. A section sends only its own
fields, so a stale page never overwrites what another section or another admin changed.

- **Details**: `title` (1 to 255, required), `description` (up to 5000; empty clears it, sent as null).
- **Player options**: `sizing`, `width` (160 to 7680), `height` (90 to 4320), `autoplay`, `mute`, `loop`,
  sent as one `embed` object.
- **Allowed websites**: add a rule (light local check: `https://host`, no path; the API normalises and
  decides), remove with a browser confirmation, "Add this shop's websites". Adding goes through
  `EmbedRuleEnsurer`, so an origin that exists with other path settings has its rule deleted and re-added
  with the new settings (the form says so). "Add this shop's websites" only adds origins from
  `config('videocore.origins')` that have no rule yet; it never replaces a rule, so a narrower path limit
  is never widened by one click. A warning shows when none of the shop's origins is allowed.
- **Protection (level 2)**: shown only when `config('videocore.embed_secret')` is set. Switching on is
  refused, naming the content, when `UsedInReferences::publicFor()` reports public content (products,
  posts, promo page); a missing secret or the API's `signing_secret_missing` tells the owner to create the
  secret in the VideoCore panel and put it in the shop configuration. Switching off always works.
- **Embed code**: URL and iframe snippet from `embedCode()`, read-only, with a copy button. Never contains
  a `vc_*` parameter.
- **Used in** / **Analytics**: `@includeIf` of `videocore::admin.library.used-in` and
  `videocore::admin.analytics.video-summary` (parameter `videoId`).
- **Danger zone**: reprocess (failed videos only), archive (modal: cannot be made playable again, storage
  stays counted), delete (modal: embeds stop at once, cannot be undone, names the content still using the
  video when the scanner is available). Delete redirects to the library list
  (`admin.videocore.library.index` when it exists, otherwise the connection page).

`409 already_archived` on archive and `409 already_deleted` on delete count as success (a retry after a
lost answer, contract section 14), as does `404 embed_rule_not_found` on remove.

## Refusals

`ApiMessages::forException()` maps contract section 13 reasons to `videocore::videos.errors.*`. A reason
without a sentence gives the generic message with the reason code and HTTP status. A `422
validation_failed` from a form's PATCH or POST is mapped onto the form's fields (the `embed.` prefix is
dropped) in a named error bag (`details`, `player`, `rules`); other keys appear under `general`.

## Header and polling

The header shows the poster (through `admin.videocore.library.poster` when that route exists, never a
presigned URL), state badge, failure reason when failed, length, size (`ByteFormatter`), dimensions,
created and updated times. For `uploading`, `validating`, `queued` and `processing` the page polls
`admin.videocore.videos.status` (JSON: `state`, `terminal`, `html`) every 5 seconds for at most 5
minutes, replaces the header, and reloads the page once the state is terminal.

## Used-in scanner

`Videos\UsedInReferences` adapts `Library\UsedInScanner::forVideo()` (label, edit URL, `isPublic`) for this page: the
protection check (`publicFor()`) and the delete confirmation list. Tests bind a stub of `UsedInReferences`;
the real scanner is exercised by the library area's own tests.
