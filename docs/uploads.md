# Uploads: the "Upload video" button and modal

Contract sections 9, 12 and 13 of the VideoCore API v1, and ADR 0012 appendix A. The file bytes go from
the browser to VideoCore's storage; the shop never receives them.

## Using it

```blade
@includeIf('videocore::admin.uploads.button')
```

Include it once on a page. It renders nothing without `videocore_manage`, and a disabled button with a
hint when `videocore.url` or `videocore.api_key` is empty. The script is inlined from
`resources/views/admin/uploads/upload-modal.cjs` (no build step; `.cjs` so node can load its pure filter in tests).

Routes (admin group, `web` middleware so CSRF applies, `videocore_manage` checked in the controller):

| Name | Method and path | Controller |
|------|-----------------|------------|
| `admin.videocore.uploads.ticket` | POST `admin/videocore/uploads/ticket` | `UploadTicketController` |
| `admin.videocore.uploads.completed` | POST `admin/videocore/uploads/completed` | `UploadCompletedController` |

## Flow

```
admin clicks "Upload video" -> modal opens (step 1: optional title; or "resume" offer, see below)
admin clicks "Continue"
  page  --POST uploads/ticket {title, resume_video_id?}--> shop
  shop  --POST /api/v1/upload-tickets (parent_origin = this request's origin, origins = config)--> VideoCore
  shop  <-- widget_url (code in the #fragment) --  VideoCore
  page  <-- {ticket_id, widget_url, videocore_origin, expires_at}  (Cache-Control: no-store)
  page: creates <iframe referrerpolicy=no-referrer>, then sets iframe.src = widget_url (script only)
  widget page --redeem, upload parts straight to the object store--> VideoCore
  widget --postMessage videocore:upload {ready | started | complete | aborted | error}--> page
  on complete:
    page --POST uploads/completed {video_id}--> shop
    shop --GET /api/v1/videos/{id} (shop key)--> VideoCore ; VideoMirror::applyItem ; answers redirect
    page navigates to admin.videocore.library.show (or the Connection page when it does not exist)
modal closes -> iframe removed from the DOM
```

Deviation from "request a ticket when the modal opens": the modal first shows an optional title field and the
ticket is requested when the admin presses "Continue" inside the modal. The title has to be known before the
ticket exists, and the 300 s code lifetime is then never wasted on a modal nobody went on with.

## Checks the page performs, and why

For every `message` event (`videoCoreUploadAcceptMessage`, pure and unit-tested):

1. A ticket is in flight (known VideoCore origin and an iframe window), otherwise everything is ignored.
2. `event.origin` equals the VideoCore origin returned with the ticket, exactly. A hostile site or a look-alike
   host cannot talk to the page. That origin is the configured `videocore.url` origin, and the server refuses
   (`unexpected_widget`) a widget URL whose origin or `/upload-widget/` path differs, so a wrong answer cannot
   point the iframe or the origin filter somewhere else. The script re-checks `https` and the origin too.
3. `event.source` is this iframe's `contentWindow`. Another frame or window on the VideoCore origin (for
   example another tab's widget, or a player) is not trusted.
4. `type === "videocore:upload"` and `version === 1` (strictly a number).
5. Only the five contract events; `started`, `complete` and `aborted` need `video_id` as a canonical lower-case
   uuid; an `error` reason must look like a code (`[a-z_]{1,64}`), else it is shown as `unknown`. Text from the
   message is never put into the DOM: the page shows its own translated text for the code.

Server side, on `complete`: the page's only input is the video id (canonical uuid, validated again by the
controller). The video is read with the shop's own key (`getVideo`), so a video of another account is the
API's 404 and writes nothing. Only then is it applied to the mirror.

Ticket endpoint:

- `parent_origin` is `EmbedOrigin::fromRequest()`: never input, https only; otherwise `not_https`/`no_origin`.
  Input fields other than `title` and `resume_video_id` are ignored.
- `origins` is `config('videocore.origins')`, so the new video is allowed on the shop automatically.
- The widget URL is a short-lived secret: `Cache-Control: no-store, private`, never logged (the controller
  logs nothing, the `UploadTicket` object redacts it in dumps), never rendered into server HTML, only set as
  the iframe `src` by script, never put in `sessionStorage`.
- API errors become translated messages through `UploadRefusal`; the server's English text never reaches
  the page.
- Guard: `UploadTicketThrottle`, 6 attempts per minute per admin (cache-backed `RateLimiter`, every attempt
  counts). Chosen below the API's 30 tickets/min per key and 10 open tickets per key, above what a person
  does by hand, so a stuck script stops locally before it burns the account's open-ticket budget.

The iframe has no `allow` attribute (the contract says the widget needs none), `referrerpolicy="no-referrer"`,
a translated title, and is removed on close, on abort and on every failure so no stale ticket URL lingers.
The iframe has `sandbox="allow-scripts allow-same-origin"` and nothing else: no `allow-top-navigation*` (a
compromised widget cannot navigate the admin window), no `allow-popups`, no `allow-forms`. `allow-scripts`: the
widget is a script app. `allow-same-origin`: the widget keeps its real origin, which its fetch/XHR part uploads to
object storage (CORS) and `history.replaceState` rely on. `allow-forms` is not needed: the widget page has no
`<form>`, only `type=button` controls and a file input (the file picker needs no token). The widget guide
documents no sandbox value. NOT verified in a real browser (manual check 9).

The sandbox does not interact with the widget page's own policy (contract section 9: `default-src 'none'`, scripts,
styles, images and connections only from the VideoCore host and its object store, `form-action 'none'`,
`frame-ancestors` the admin origin): a response CSP governs the widget document, the sandbox attribute limits what
the frame may do on top of it. With `allow-same-origin` the page keeps its real origin, so `'self'` and the storage
CORS check match and `event.origin` on the shop side is the VideoCore origin (an opaque origin would make it
`"null"` and the message filter would drop every message). Reasoned from the contract, not run in a browser.

The widget page can also answer `404`, `429 rate_limited` and `503 rate_limiter_unavailable` (an HTML or JSON body in
the frame, never a message). An iframe has no error event for an HTTP status, so the modal waits at most 20 seconds
(`VIDEOCORE_UPLOAD_READY_TIMEOUT_MS` in `upload-modal.cjs`) for the `ready` message and then removes the frame and
shows the `widget_not_ready` text with the retry button. Any accepted message cancels the wait.

The widget URL is checked on both sides strictly: the server (`UploadWidgetOrigin`, League Uri) and the script
refuse a non-https URL, userinfo, a backslash or control character, a host other than the configured VideoCore
host, and a path outside `/upload-widget/`.

`uploads/completed` is limited per admin by `UploadCompletedThrottle`
(`videocore.uploads.completed_per_minute`, default 20; answers 429 `local_throttle` with `Retry-After`).
Throttle keys use the user identifier as a string, so UUID ids do not share a bucket.

## Closing and resuming

Closing the modal while `started` was received and no terminal event has arrived asks for confirmation (the
upload stops); leaving the page asks too (`beforeunload`).

`sessionStorage` key `videocore.upload.pending` holds only `{video_id}` of the last `started` upload. It is
cleared on `complete`, `aborted`, on choosing "start new", and when the API answers `upload_not_resumable`.
When the modal opens and a pending id exists, the page offers "Resume" or "Start a new upload". Resume requests
a ticket with `resume_video_id`; the widget then asks the admin to pick the same file again (contract
"Resuming after a reload"). Nothing more is invented: no part bookkeeping is done by the shop. Resume only works
for uploads opened by a ticket of this same key, and a new redemption invalidates an older widget of that upload.

## Manual browser checks (a real VideoCore instance, not automated; the widget did not run when this was built)

1. Admin on https: the button shows for a `videocore_manage` user; not for `videocore_access` only; disabled
   with the hint when the URL or key is unset.
2. Open modal, type a title, Continue: the iframe loads the widget, status says to choose a file, the browser
   address of the iframe has no `#code` after load, and the page HTML source never contains `upload-widget/`.
3. Upload a real file: `started`, progress inside the widget, `complete`, the page confirms, the library row
   appears (mirror) and the page redirects; the video has the shop origins as embed rules in VideoCore.
4. Close the modal mid-upload: confirm dialog; Cancel keeps uploading; OK stops it and removes the iframe.
5. Reload mid-upload, reopen the modal: the resume offer shows; Resume, pick the same file: it continues from
   the stored parts; pick a different size: the widget refuses it.
6. Messages from elsewhere are ignored: from the console of the admin page, `postMessage` a fake `complete`
   from the page itself (origin is the shop, not VideoCore) and from a second tab's widget: nothing happens.
7. Refusals: with billing inactive, with ten unused tickets open, with a revoked key: each shows its own
   message in the modal.
8. Open the modal seven times in a minute: the seventh answer is the local throttle message.
9. Check the iframe works with its `sandbox="allow-scripts allow-same-origin"` attribute (file picker, upload, postMessage),
   and that the widget's CSP `frame-ancestors` accepts this admin origin behind the production proxy.
10. Network tab: the ticket response has `Cache-Control: no-store`; the web server access log has no `code=`.
