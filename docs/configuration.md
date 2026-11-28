# Configuration

Every key lives in `config/videocore.php` (publish it with `php artisan vendor:publish --tag=videocore-config`)
and is documented there. This page groups the keys that adapt the package to a shop, and gives two complete
profiles. Secrets (`VIDEOCORE_API_KEY`, `VIDEOCORE_EMBED_SECRET`, `VIDEOCORE_WEBHOOK_SECRET`) always come from
the environment.

## Shop seams

| Key | Default | What it changes |
|-----|---------|-----------------|
| `content` | the shared CoreShop schema | Where each content type stores its translated video URL: model, translation table, foreign key, locale, URL and title columns, `lesson` or `public` context, parent type and parent key. An entry set to `null` switches the type off. Read by the "used in" scan, `videocore:adopt`, the attachment rules, the lesson player and the access rule. |
| `extra_sources` | `[]` | Config keys whose value is a public video URL (a promo page). A list of keys, or key => label (the label is translated). |
| `localization` | `false` | Wrap the package's web routes in mcamara/laravel-localization's locale prefix and middleware. Ignored when that package is not installed. |
| `admin.driver` | `auto` | `blade`, `filament`, `none` or `auto` (Filament with a registered panel, else Blade when yajra/laravel-datatables-oracle is installed, else none). An explicit `blade` without yajra stops the boot with a clear message. |
| `admin.prefix`, `admin.middleware` | `admin/videocore`, `['web', 'auth']` | URI prefix and middleware of the Blade pages (`admin.videocore.*`). |
| `admin.blade.layout` | `layouts.admin` | The host layout the Blade pages extend; they fill its `content` and `scripts` sections, so the layout must `@yield` both. |
| `admin.blade.edit_routes` | `admin.webinars.edit` and so on | Host edit pages linked from "used in". A route that does not exist yields no link. |
| `admin.endpoints.prefix`, `admin.endpoints.middleware` | `admin/videocore`, `['web', 'auth']` | The endpoints both admin drivers use: upload ticket, upload completed, poster, picker search (`videocore.api.*`). |
| `player.prefix`, `player.name`, `player.middleware` | `customer`, `customer.videocore.`, `['web', 'auth']` | The lesson player's sign endpoint: `POST {prefix}/videocore/sign`, route `{name}sign`. |
| `player.gate` | `null` | An extra ability the customer must have to get a signature (a refusal is a 404). |
| `permissions.driver` | `auto` | `coreshop9`, `spatie`, `none` or `auto` (spatie when installed, else CoreShop 9 when its tables exist, else none). |
| `permissions.coreshop9.reference` | `setting_access` | CoreShop 9: roles holding this permission receive `videocore_access` and `videocore_manage`. |
| `permissions.spatie.guard`, `permissions.spatie.roles` | `web`, `['super_admin', 'admin']` | spatie: guard of the two permissions and the roles that receive them. |
| `lesson_access.*` | see below | The default lesson access rule. |

### Lesson access

The sign endpoint, and the lesson player before it renders anything, ask `Contracts\LessonAccess`. The default
(`Host\DefaultLessonAccess`) refuses unless all of these hold:

1. the subject exists, and so do its part and webinar;
2. the subject, its part and its webinar are active (`lesson_access.active_columns`, null disables a check);
3. a `user_webinar` row links the customer to the webinar with `access_denied` false (`lesson_access.enrolment`;
   the denied column is checked only when it exists);
4. drip release: when `lesson_access.release_service` resolves (`auto` tries
   `lesson_access.release_service_candidates`, by default the CoreShop `WebinarReleaseService`), the part, or an
   element's part, must be unlocked: `isUnlocked($user, $part)` with the user model and the part model.
   **Fail closed:** when `webinar_parts.webinar_release_step_id` exists but no service resolves, every part and
   element is refused and `videocore:doctor` fails.

A refused viewer sees nothing where the player would be (not even the component's slot). A shop with another
rule binds its own `Core45\VideoCore\Contracts\LessonAccess` in a service provider.

### Permissions under Filament Shield

Shield syncs only the permissions its role form lists. Add both names to `config/filament-shield.php`, and show
the custom permissions tab, or the next role save removes them:

```php
'shield_resource' => ['tabs' => ['custom_permissions' => true /* ... */]],
'custom_permissions' => ['videocore_access', 'videocore_manage'],
```

`videocore:doctor` checks both.

## CoreShop 9 profile

The original Blade host (CoreUI admin, yajra DataTables, its own permission tables, localized routes):

```php
// config/videocore.php (published), the keys that differ from the defaults
'localization' => true,

'admin' => [
    'driver' => 'blade',
    'prefix' => 'admin/videocore',
    'middleware' => ['web', 'auth', 'verified', 'staffmember'],
    'blade' => [
        'layout' => 'layouts.admin',
        // edit_routes: the defaults (admin.webinars.edit, admin.webinar-parts.edit,
        // admin.webinar-part-elements.edit, admin.posts.edit, admin.products.edit)
    ],
    'endpoints' => [
        'prefix' => 'admin/videocore',
        'middleware' => ['web', 'auth', 'verified', 'staffmember'],
    ],
],

'player' => [
    'prefix' => 'customer',
    'name' => 'customer.videocore.',
    'middleware' => ['web', 'auth'],
    'gate' => 'customer_panel_access',
],

'permissions' => [
    'driver' => 'coreshop9',
    'coreshop9' => ['reference' => 'setting_access'],
],

'extra_sources' => [
    'coreshop.promo_free_lesson_video_url' => 'Free lesson page',
],
```

Requires `yajra/laravel-datatables-oracle`, `mcamara/laravel-localization` and `astrotomic/laravel-translatable`.
Note that the default access rule is stricter than the shop's own lesson page: it also checks `access_denied` and
the `active` flags.

## Filament profile

A Filament 5 shop with Filament Shield and spatie/laravel-permission:

```php
'admin' => [
    'driver' => 'filament', // or leave 'auto'
    'endpoints' => [
        'prefix' => 'admin/videocore',
        'middleware' => ['web', 'auth'],
    ],
],

'player' => [
    'prefix' => 'dashboard',
    'name' => 'dashboard.videocore.',
    'middleware' => ['web', 'auth', 'verified'],
    'gate' => null,
],

'permissions' => [
    'driver' => 'spatie', // or leave 'auto'
    'spatie' => ['guard' => 'web', 'roles' => ['super_admin', 'admin']],
],

// Shops with drip release: nothing to set; 'release_service' => 'auto' finds
// App\Services\Webinar\WebinarReleaseService. Run php artisan videocore:doctor to confirm.
```

Then list both permissions in `filament-shield.custom_permissions` (above) and register the plugin in the
panel. yajra DataTables is not needed.
