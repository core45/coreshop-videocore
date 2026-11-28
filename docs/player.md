# Customer player (`<x-videocore::player>`) and the sign endpoint

The player area puts VideoCore videos on shop pages. It has two parts: a Blade component, and a customer
endpoint that checks course access and returns a short-lived signed embed URL. The API contract
(`docs/api/v1.md` in the VideoCore repository, sections 11 and 14) and `docs/guides/signed-embeds.md` are
binding.

Files: `resources/views/components/player.blade.php` (anonymous component), `src/Player/*` (the logic),
`resources/views/player/player.cjs` (the script), `resources/views/player/script.blade.php` (config and
script tags), `resources/views/player/assets.blade.php` (the Livewire `@assets` wrapper),
`src/Http/Controllers/Customer/SignController.php`, `routes/customer/player.php`,
`resources/lang/*/player.php`, `src/Doctor/Checks/SigningOriginCheck.php`. The script's browser lifecycle is
tested in `tests/js/` (`composer test:js`).

## The two protection levels

- **Level 1, every video.** The video has an embed rule for each shop origin, so VideoCore plays it only
  on the shop's own pages. The page uses the plain embed URL. Anyone who can open the page can watch.
- **Level 2, opt-in per video** (`require_signed_embed` on the VideoCore side). The player also needs a
  signature that only the shop can make, because only the shop holds the signing secret
  (`VIDEOCORE_EMBED_SECRET`). The shop signs only for a customer who bought the course. The page itself
  never holds a signed URL.

## Using the component

The caller always chooses the context, and the `context` attribute is required: the component never guesses
it from the URL, and a missing or empty `context` throws an `InvalidArgumentException` (a programming error).

```blade
{{-- products, blog posts, promo pages --}}
<x-videocore::player context="public" :url="$product->video" :title="$product->name">
    <x-youtube-facade :url="$product->video" />   {{-- shown when the URL is not a VideoCore URL --}}
</x-videocore::player>

{{-- the lesson page: webinar, part or element --}}
<x-videocore::player context="lesson" :subject="$webinarPart" :title="$webinarPart->name">
    <iframe src="{{ $webinarPart->iframe }}" ...></iframe>   {{-- existing markup for YouTube/Vimeo --}}
</x-videocore::player>
```

| Context and URL | What is rendered |
|-----------------|------------------|
| `lesson`, a viewer the lesson access rule refuses, or a guest | Nothing at all, not even the slot, whatever the stored URL is (VideoCore, YouTube, Vimeo). The rule runs before the URL is read. |
| Not a VideoCore embed URL of `videocore.url` (YouTube, Vimeo, empty, anything else) | Only the slot. The host's markup keeps working. In `lesson` context only for a viewer the rule allows. |
| `public` | A plain iframe with the canonical URL (`VideoCoreUrl::canonical()`, no `vc_*`), lazy loaded. It is never signed. A level 2 video on a public page shows the player's own "unavailable" screen. That is intended (fail closed). |
| `lesson`, no `videocore.embed_secret` | A plain iframe with the canonical URL, not lazy loaded (level 1). |
| `lesson`, secret set | A click-to-play placeholder. It holds only the subject type (`webinar`, `part`, `element`), its id and the locale. It holds no video id and no URL. |

Every iframe gets `allow="autoplay; fullscreen; picture-in-picture"`,
`referrerpolicy="no-referrer-when-downgrade"` (the player learns the embedding page from the referrer; never
`no-referrer`), `allowfullscreen` and a title. `locale` defaults to `app()->getLocale()`. A missing or
unknown context, or a lesson without a `Webinar`, `WebinarPart` or `WebinarPartElement` subject, throws an
exception: that is a programming error.

The lesson's video is read from the subject's translated `iframe` attribute
(`Player\LessonVideo::storedValue()`, with the same fallback as `$webinar->iframe`). The component and the
endpoint both use this function, so they always agree on the video.

## What the lesson page does, step by step (level 2)

1. The server renders one placeholder per webinar, part and element video. The script comes once per page,
   with a small config: the sign route (`route('customer.videocore.sign')`) and the translated notices. How it
   arrives depends on the host (see [Script delivery](#script-delivery)).
2. The customer clicks the play button (a real `<button>`, so it works with Enter or Space).
3. The script sends `POST /customer/videocore/sign` with `{type, id, locale}`. It uses `fetch`, the CSRF
   token from the `csrf-token` meta tag and `Accept: application/json`. A redirect, a non-JSON body or no
   answer within 8 seconds counts as a refusal.
4. The endpoint checks, in this order:
   1. the customer is logged in (`auth`; a guest gets 401 JSON);
   2. the optional `videocore.player.gate` ability (CoreShop 9 profile: `customer_panel_access`), otherwise 404;
   3. the per-customer throttle (`videocore.sign.per_minute`, 60). Every attempt counts. Over the limit
      it answers 429 `{code: "throttled"}` with `Retry-After`;
   4. the input: `type` is one of the three, `id` is an integer, and `locale` is configured (otherwise 422
      or 404);
   5. the lesson access rule (`Contracts\LessonAccess`, default `Host\DefaultLessonAccess`, see
      [configuration.md](configuration.md#lesson-access)): the subject, its part and its webinar resolve and are
      active, a `user_webinar` row without `access_denied` exists, and a drip-released part is unlocked (fail
      closed when the drip column exists without a release service). A subject that does not exist and one the
      customer may not watch get the same 404. The component runs the same rule before it renders anything;
   6. the stored URL for that subject and locale. Empty gives 422 `no_video`. Not a VideoCore URL gives
      422 `not_videocore`;
   7. the signing mode (`EmbedSigning::isOffered()`, the same rule the page uses): a secret is set, or
      `sign.mode` is `server`. Otherwise it answers 409 `signing_disabled` and calls nothing;
   8. the origin: `EmbedOrigin::fromRequest()` must pass `EmbedOrigin::isAllowed()` against
      `videocore.origins`. Otherwise it answers 403 `origin_not_allowed` and logs one warning: the origin
      it saw, and a hint to check the trusted proxies and run `php artisan videocore:doctor`;
   9. in `server` mode only, the shop-wide cap (`videocore.sign.server_per_minute`, 100). Over it the
      endpoint answers 429 `{code: "throttled"}` with `Retry-After` and calls nothing. Local signing is not
      capped. See [server-side-signing.md](server-side-signing.md#rate-limits-and-why-a-busy-shop-should-sign-locally);
   10. it signs (locally with `EmbedSigner`, or through VideoCore in `server` mode) for the stored video id and
      that origin, valid for 300 seconds. It binds the visitor's address only when `videocore.sign.bind_ip` is
      true. When VideoCore itself answers 429, the endpoint answers 429 `throttled` with VideoCore's
      `Retry-After`.

   The answer is `{url, expires}`, with `Cache-Control: no-store, private`. The client never sends a
   video id or a URL; if it does, they are ignored.
5. The script creates the iframe with the returned URL. The URL lives only in the iframe's `src`.
6. On a refusal it shows a translated notice: access ended, session expired, too many attempts,
   "reload the page" (the content changed and is no longer a VideoCore video), or "unavailable".

## Script delivery

The component picks the delivery when it renders, and loading the script twice is harmless (it starts once per
window).

| Host | Delivery | What the layout needs |
|------|----------|-----------------------|
| `livewire/livewire` installed (any page, inside or outside a Livewire component) | Livewire 4 `@assets`: Livewire puts the config and the script into `<head>` once per page. When the first player appears in a later Livewire update, the update carries the script. | Nothing. |
| No Livewire | `@once` + `@push('scripts')` | The layout prints `@stack('scripts')`. |

The choice is made with `class_exists(Livewire\Livewire::class)` and `@assets` sits in its own partial, so a
shop without Livewire never compiles that directive. After installing or removing Livewire, run
`php artisan view:clear`.

The script binds nothing per player. One delegated `click` listener on the document starts any placeholder,
including one inserted after the page loaded (a Livewire update or morph, `x-if`, any script). The play
control is a real `<button>`, so Enter and Space reach the same listener. A `MutationObserver` cancels the
sign request of a placeholder that leaves the page or switches to another subject: its timers stop, the request
is aborted, and a late answer is ignored. A renewal request is answered only for a player whose box and iframe
are still on the page. Each of these decisions checks `isConnected` itself as well, so nothing depends on the
observer running first.

## Lesson players in Livewire shops

The component root carries a `wire:key`. For a lesson it is `videocore-player-{type}-{id}`, from the subject
only and never from the video. For a public player it is built from a hash of the canonical URL. The element
that receives the iframe the script creates (`data-videocore-stage`) is `wire:ignore`. As a result:

- a re-render of the same subject (for example "mark as watched") keeps the iframe, the playback and the
  renewal channel;
- switching to another subject has another key, so Livewire replaces the player. The old player is pruned,
  and its pending signature is cancelled.

### The Livewire lesson player (`resources/views/livewire/dashboard/webinar-player.blade.php`)

The shop's `WebinarPlayer` component exposes the current subject. It resolves the subject only inside the
mounted webinar, like `selectContent()` does:

```php
use Livewire\Attributes\Computed;

#[Computed]
public function currentSubject(): Webinar|WebinarPart|WebinarPartElement|null
{
    return match ($this->currentType) {
        'webinar' => $this->webinar,
        'part' => $this->webinar->parts->find($this->currentId),
        'element' => $this->webinar->elements->find($this->currentId),
        default => null,
    };
}
```

In the view, the existing iframe block becomes:

```blade
@if($currentIframe !== '' && $this->currentSubject !== null)
    <div wire:key="lesson-{{ $currentType }}-{{ $currentId }}">
        <x-videocore::player context="lesson" :subject="$this->currentSubject" :title="$currentTitle">
            <div class="aspect-video rounded-lg overflow-hidden bg-black">
                <iframe class="w-full h-full"
                        src="{{ $currentIframe }}"
                        title="{{ $currentTitle }}"
                        frameborder="0"
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                        allowfullscreen></iframe>
            </div>
        </x-videocore::player>
    </div>
@endif
```

- Keep the shop's own guard around the component. Some shops call the variable `$playerUrl` (nullable)
  instead of `$currentIframe`. In that case write `@if($playerUrl !== null && $this->currentSubject !== null)`
  and `src="{{ $playerUrl }}"`. The shop blanks that variable for drip-locked content, but the component reads
  the video from the subject. Without the guard, a locked part would render its player.
- The outer `wire:key` covers the slot (YouTube, Vimeo). The slot has no component root to carry a key, so
  without it Livewire would morph the old iframe's `src` in place.
- The slot keeps the shop's markup unchanged, so non-VideoCore videos look as before.

### The webinar page (`resources/views/dashboard/webinars/show.blade.php`)

Where the webinar page also renders the webinar's own video outside the Livewire component, replace that
iframe in the same way:

```blade
@if($webinar->iframe)
    <div class="border-t border-gray-200 p-6">
        <x-videocore::player context="lesson" :subject="$webinar" :title="$webinar->name">
            <div class="aspect-video rounded-lg overflow-hidden bg-black">
                <iframe class="w-full h-full"
                        src="{{ $webinar->iframe }}"
                        title="{{ $webinar->name }}"
                        frameborder="0"
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                        allowfullscreen></iframe>
            </div>
        </x-videocore::player>
    </div>
@endif
```

This page is not a Livewire view, but the script still arrives through `@assets`, once for both players on
the page.

## What a signature guarantees, and what it does not

- It proves the shop signed this video for this origin, recently. Another website, or a copied page
  without the shop's server, cannot start the video.
- It is a bearer value. Whoever holds the link can use it for up to 300 seconds, and it starts at most
  6 sessions. A session, once started, plays for up to 4 hours without a new signature.
- Address binding (`vc_ip`, off by default) narrows this to the visitor's network. It breaks customers
  whose address changes during the lesson.
- It does not stop a customer who may watch from recording the screen or sharing their account.
- Revoking access (`RevokeAccessToVirtualProductJob` detaches the pivot row) takes effect at the next
  sign request: a new lesson load or the next renewal. A session already playing continues until its
  next reconnection.

Never store or log a signed URL, `vc_sig` or the secret. The endpoint logs neither, and the tests check
this.

## Renewal (contract section 11)

When a reconnection is refused because the signature expired or was used up, the player posts
`{type: "videocore:player", version: 1, event: "signature-needed", request_id, video_id}` to the shop's
origin. The script acts on it only when all of these hold:

- `event.origin` equals the VideoCore origin of that player. The script takes that origin from the signed
  URL, so it never appears in the page;
- `event.source` is that player's iframe `contentWindow`;
- `type`, `version`, `event`, a UUID `request_id`, and the `video_id` of that player all match.

It then calls the sign endpoint again, so the access check runs again. It posts
`{type: "videocore:player-renewal", version: 1, request_id, vc_exp, vc_sig[, vc_ip]}`, taken from the
returned URL, to that iframe with target origin = the VideoCore origin, never `'*'`. If the endpoint
refuses (access revoked, logged out, throttled) or cannot answer, it posts the contract's declined answer
`{type: "videocore:player-renewal", version: 1, request_id, declined: true}` to the same iframe and origin, so
the player stops waiting at once. The page then shows a notice. One script instance serves every player on the page.

A throttled answer (HTTP 429, either the per-customer limit or, in `server` mode, the shop-wide cap) is retried:
the script reads `Retry-After` (seconds; anything but a small positive integer is ignored, default wait 2 s), waits
that long plus up to 250 ms of jitter (never more than 10 s), and tries again, 3 attempts in total. A network error or
a 5xx gets one retry after about 0.5 s; other errors (no access, signing disabled, not found, any other 4xx) are not
retried. On the first play the retries are silent, then "too many attempts" appears and the play button works again.
On a renewal the whole sequence must fit in 8.5 s, because the VideoCore player waits 10 s for an answer
(`RENEWAL_TIMEOUT_MS` in its `player-renewal.js`); only when the retries are used up (or the error is final) does the
script post `declined: true`, which the contract makes terminal for that player, so the viewer has to reload the page.
Every retried answer goes through the same URL, origin and video checks. Timers are cleared when the player element is
removed from the page. Signing locally avoids the shop-wide cap altogether.

The pure parts (message validation, reading `vc_exp`/`vc_sig`/`vc_ip` from the URL, building the answer, and
the retry planning) are the first functions in `player.cjs`, exported for node. `tests/js/player.test.cjs` runs
the whole script under node with a small DOM stand-in (`tests/js/dom-shim.cjs`, no dependencies). It covers a
player inserted after load, a double include, a pending request for a removed or switched player, and renewal
only for an attached player from the VideoCore origin. Run it with `composer test:js`.

## Configuration and doctor

| Key | Default | Meaning |
|-----|---------|---------|
| `videocore.embed_secret` | none | Without it, lessons use level 1 (plain iframe). |
| `videocore.origins` | `APP_URL` origin | The origins the shop signs for. The origin Laravel sees for the request must be one of them. |
| `videocore.sign.bind_ip` | `false` | Bind signatures to the visitor's address (`vc_ip=1`). |
| `videocore.sign.per_minute` | `60` | Sign requests per customer per minute. |
| `videocore.sign.server_per_minute` | `100` | Signatures the whole shop may ask VideoCore for per minute (`server` mode only). |

`videocore:doctor` check "Signed lesson embeds" (order 85):

- OK, with the text "signed lesson embeds are off: level 1", when no secret is set (level 1 is the normal default);
- FAIL when a secret is set but `videocore.origins` is empty or holds a non-canonical origin;
- otherwise OK. It reminds you that, behind a proxy, the trusted proxies must forward the real scheme and
  host.

## Signing mode

`videocore.sign.mode` (`VIDEOCORE_SIGN_MODE`: `auto`, `local`, `server`) chooses who signs. See
[server-side-signing.md](server-side-signing.md). In `auto` without a secret the lesson page stays on level 1;
only an explicit `server` offers level 2 without a local secret.

## Address binding trade-off

With `videocore.sign.bind_ip` off (the default) a signature is a bearer value for 300 seconds, so a paying
customer could relay it. Turning it on stops that, but breaks playback when the visitor's address differs between
the shop and VideoCore (IPv4 versus IPv6, mobile networks, some proxies). `videocore.sign.per_minute` limits how
many signatures one customer can collect.

## Limits

- Access is decided by the same rule as the lesson page: a `user_webinar` row. The `access_denied` and `active`
  flags and the order's paid state are not checked, exactly like the host page today.
- Revoking access stops new playback sessions. A signature already issued stays valid up to 300 seconds, and a
  running session up to 4 hours.

## Manual browser checks

Run these on the real lesson page after the wiring task, with a level 2 video, a customer who owns the
webinar, and the developer tools open.

1. View the page source. No `/embed/`, no video id, no VideoCore host and no `vc_` appear outside the
   inlined script.
2. Press Tab to reach a play button, then Enter. Exactly one POST goes to `/customer/videocore/sign`. Its
   response has `Cache-Control: no-store`, and the video plays.
3. Play two players on the page (webinar plus a part). Each makes its own request and plays.
4. Log out in another tab, then click another player. The access notice appears and no iframe is created.
5. Remove the customer's `user_webinar` row and reload. The sign request gets 404.
6. Renewal: use a short platform signature lifetime on a test server, or wait more than 300 seconds and
   force a reconnection (go offline briefly). Then check:
   - the network tab shows a second sign request;
   - the player continues;
   - the console shows no `postMessage` target-origin errors.
7. Revoke access, then force a reconnection. The page posts the declined answer, the notice appears, and the player
   shows "unavailable" at once.
8. Firefox: repeat step 2. The player must start, which shows that the referrer reaches it.
9. A public product page with the same level 2 video shows the player's "unavailable" screen and makes
   no sign request.
10. Livewire lesson player: play a part, then click "mark as watched". The video keeps playing, with no new
    sign request.
11. Switch to another part while the first one plays. The old iframe disappears, and the new placeholder
    plays on click with its own sign request.
12. Click play, and switch to another part before the video appears (throttle the network in the
    developer tools). No video of the first part appears in the new player.
13. Switch between a Vimeo or YouTube lesson and a VideoCore lesson, both ways, several times. Each switch
    shows the right video.
