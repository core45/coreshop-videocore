# Host integration map (the first host shop)

Where the host application writes and shows video URLs, and how customer access is decided.
Mapped read-only on 2026-11-22 at host commit `7d6543f`. Line numbers are leads: re-read the
lines before relying on one.

## Host main merged (04a005e)

Host `main` at `04a005e` (VideoCore host support in `VideoUrl`, `allowFor()`,
`referrerPolicyFor()`, `videos:replace-vimeo`, `PromoVideoHost`) is merged into this branch. Since
then `VideoUrl` recognises VideoCore links only through `VideoCoreUrl::tryParse()` and checks them
with `VideoAttachment::normalize()` for the right context; every write path below runs
`afterStored()` after its commit. What was done is listed in `docs/videocore/README.md`, section
"Done after the merge". Keep VideoCore-specific logic inside the package.

## Video URL columns (five, not six)

All are Astrotomic translatable attributes with no mutator or cast.

| Column | Table | Model |
|--------|-------|-------|
| `iframe` (longText) | `webinar_translations` | `App\Models\Webinar` |
| `iframe` (longText) | `webinar_part_translations` | `App\Models\WebinarPart` |
| `iframe` (longText) | `webinar_part_element_translations` | `App\Models\WebinarPartElement` |
| `video` (string 255) | `post_translations` | `App\Models\Post` |
| `video` (string 255) | `product_translations` | `App\Models\Product` |

Subscription plans have no `video` column. `front/subscription-plans/show.blade.php:157-159` and
`SEOService.php:242-243` read a property that is always null. Dead code; leave it alone.

Seeders store Vimeo URLs with query strings and literal `&amp;`. Any URL parser must cope.
`product_translations.video` and `post_translations.video` hold 255 characters: never store a
signed URL (it would not fit, and it must never be stored anyway).

## Write paths

**Admin forms** (ten Blade files, a field per locale inside `@foreach($langs as $lang)`):

- Webinars, parts, elements: `<textarea name="iframe[{{ $lang }}]">` in
  `resources/views/admin/{webinars,webinarParts,webinarPartElements}/{create,edit}.blade.php`.
- Posts, products: `<input type="text" name="video[{{ $lang }}]">` in
  `resources/views/admin/{posts,products}/{create,edit}.blade.php`.

**Admin persistence.** Every controller calls
`TranslatableDataTrait::prepareData()` (`app/Http/Controllers/Traits/TranslatableDataTrait.php:22-50`),
which copies `$request->{attr}[$lang] ?? ''` for each configured locale, then `Model::create()` or
`->update()`: `WebinarController` (store 73-75, update 103-105), `WebinarPartController` (78-80,
113-115), `WebinarPartElementController` (78-80, 113-115), `PostController` (87, 126),
`ProductController` (207-209, 295-301).

**Admin validation today.** All six admin requests validate the values with
`Core45\VideoCore\Rules\AttachableVideo`: `StoreWebinarRequest` and `UpdateWebinarRequest` (shared by
webinars, parts and elements; rule on the `iframe` values, lesson context via
`AttachmentContext::lesson()`), `StorePostRequest` and `UpdatePostRequest` (rule on `video.*`, post
context), `StoreProductRequest` and `UpdateProductRequest` (rule on `video.*`, product context via
`AttachmentContext::forType(...)`). See `docs/attachment.md`.

**Other writers.**

- `app/Services/ProductService.php` re-checks `video` when a product is cloned (`PostVideo::clean()` in
  the product context; a refused value is not copied, the clone's field is empty and a warning is logged;
  recommended default - revisit) and then runs `App\Support\ShopContent\VideoCoreAfterWrite::afterCommit()`.
- MCP and REST tools (`app/Mcp/Shop{Webinars,Posts,Products}/Tools/*`) go through
  `App\Actions\ShopWebinars\WebinarWriter` (`VideoUrl::clean` with the lesson context) and
  `App\Actions\ShopPosts\PostVideo::cleanTranslations` (Post or Product context, used by
  `PostWriter` and `ProductWriter`), then the generic `App\Support\ShopContent\TranslationWriter`
  (it stores the already cleaned values). Each writer queues `VideoCoreAfterWrite::afterCommit()`:
  embed rules and the "used in" refresh after the transaction commits; a failure is logged as a
  warning and never fails the write. `App\Support\ShopContent\ContentWrite` adds those warnings to the
  answer as an optional `warnings` list of strings (absent when empty; not replayed for an idempotent
  retry; recommended default - revisit). The tree has no REST write route for these records, only the MCP
  tools.
- `videos:replace-vimeo` builds each new URL on the configured VideoCore host, checks it through
  `VideoUrl::clean()` for the column's context (refused rows stay unchanged and are listed), and
  runs the same post-save step after its transaction.
- `VideoUrl::clean()` accepts a VideoCore embed URL (package parser, mirror check while the package
  is configured, canonical form), refuses any other URL on a VideoCore host, and otherwise accepts an
  https URL on an exact allow-listed YouTube or Vimeo host, up to 500 characters, keeping the query.

## Render paths

| View | Value | Audience |
|------|-------|----------|
| `resources/views/customer/webinars/show.blade.php:22-24, 47-49, 70-72` | webinar, part and element `iframe`, three raw `<iframe src="{{ }}">` blocks, all loaded at once | logged-in customer who owns the webinar |
| `resources/views/front/products/show.blade.php:277-279` | `<x-youtube-facade :url="$product->video">` | public |
| `resources/views/front/blog/show.blade.php:33-35` | `<x-youtube-facade :url="$post->video">` | public |
| `resources/views/front/static/promo-1-free-lesson.blade.php:16-18` | hard-coded Vimeo iframe | public, unlisted |
| `app/Services/SEOService.php:109-110, 172-173` | raw value in the `og:video` meta tag | public |

`resources/views/components/youtube-facade.blade.php`: a YouTube id gets a click-to-play Alpine
facade; anything else that starts with `https://` gets a plain `<iframe loading="lazy">`.

No response caching exists in the application (no cache middleware, no cache package). The web
server configuration was not inspected.

## Customer access rule (repeat it exactly)

`App\Http\Controllers\Customer\WebinarController::show` (lines 49-60), route
`GET /customer/webinar/{id}` named `customer.webinar.show`, middleware `auth` inside the localized
group:

1. the user is authenticated;
2. `Gate::allows('customer_panel_access')`, otherwise 404;
3. `Webinar::whereHas('users', fn ($q) => $q->where('user_id', auth()->id()))->findOrFail($id)`
   (pivot table `user_webinar`).

Not checked today, and therefore not to be added silently: the pivot's `access_denied` flag (never
read anywhere), the `active` flags of webinars, parts and elements, and the order's paid state.
Access is granted by `GrantAccessToVirtualProductJob` and removed by
`RevokeAccessToVirtualProductJob` (detach), both dispatched from `OrderObserver`.

Parts and elements have no customer route. To decide access for one, resolve element to part
(`webinar_part_elements.webinar_part_id`) to webinar (`WebinarPart::webinar()`), then apply the
rule above. `WebinarPartElement` has no `part()` relation; `App\Actions\ShopWebinars\WebinarAccess::webinarIdOf()`
already resolves the chain.

## Frontend facts

**Customer and public pages** extend `layouts.front`: CSRF meta tag present (line 15), stacks
`head`, `styles`, `priority-scripts`, `scripts`. Vite entries are `resources/js/app.js` and
`resources/sass/app.scss` only. Alpine is NOT imported by the bundle; it arrives through
Livewire's automatic asset injection (the cart counter component is in the shared header). No
axios. Use `fetch` with the CSRF token from the meta tag.

**Admin pages** extend `layouts.admin`: no Vite. Bootstrap 4.1, jQuery 3.3.1, CoreUI 3.2, DataTables
1.10 with Buttons and Select, select2, Font Awesome, all from CDNs or `public/admin`. Sections
`styles` and `scripts` (`@section('scripts') @parent ... @endsection`). `window._token` holds the
CSRF token. Modals are Bootstrap 4 (`data-toggle="modal"`). AJAX is `$.ajax` with the header
`'x-csrf-token': _token`. Server-side DataTables example: `WebinarController::index` (lines 32-62)
with `resources/views/admin/webinars/index.blade.php` (lines 18, 68-86) and the shared
`admin/partials/datatablesActions.blade.php`.

Admin route group: prefix `admin`, name `admin.`, middleware `auth`, `verified`, `staffmember`,
inside the localized group; permission checks in controllers with `abort_if(Gate::denies(...), 403)`.

## Request origin, headers, scheduler, HTTP

- `bootstrap/app.php:64-70` trusts the forwarded For, Host, Port, Proto and AWS ELB headers with
  `at: null`. No `URL::forceScheme` or `forceRootUrl`. The origin Laravel reports behind the
  production proxy was not verified.
- `App\Http\Middleware\SecurityHeaders` sets `Referrer-Policy: strict-origin-when-cross-origin`
  for every web response. The VideoCore player reads the embedding page from the referrer, so the
  player iframe itself needs `referrerpolicy="no-referrer-when-downgrade"`.
- No Content-Security-Policy in the application.
- Scheduled commands are registered in `bootstrap/app.php:73-77` (`withSchedule`).
- The Http facade is used once in the host; there is no `Http::fake` precedent. Tests for the
  package bind a fake `VideoCoreApi` implementation.
- Host defaults: `QUEUE_CONNECTION=sync`, file cache.
