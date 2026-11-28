# Filament 5 plugin

Shops with a Filament 5 admin get the VideoCore pages and a video field from `Core45\VideoCore\Filament`.
Filament stays optional for the package (`suggest`, and a Composer `conflict` outside 5.x); the plugin also
checks the installed major version when the panel registers it and stops with a clear message otherwise.

## Install

1. Keep `videocore.admin.driver` at `auto` (or set `filament`). With a panel registered, `auto` serves the
   shared endpoints (`videocore.api.*`: upload ticket and completion, poster, picker search) and no Blade admin
   page. yajra DataTables is not needed.
2. Register the plugin in the panel provider. Nothing is attached automatically:

```php
use Core45\VideoCore\Filament\VideoCorePlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugins([
            FilamentShieldPlugin::make(),
            VideoCorePlugin::make()
                ->navigationGroup(NavigationGroup::Cms) // a string, a navigation group enum case, or null
                ->navigationSort(10),                    // optional: position of the first page
        ]);
}
```

   Without `navigationGroup()` the pages sit in a translated "Videos" group. A panel that registers its groups
   through an enum (`->navigationGroups(NavigationGroup::class)`) needs a case for the group you pass, or pass
   a plain string.
3. Install the permissions (the package migration does it; `php artisan videocore:permissions` repeats it) and
   list both in Filament Shield, with the custom permissions tab shown. Shield syncs only the permissions its
   role form lists, so without this the next role save removes them:

```php
// config/filament-shield.php
'shield_resource' => [
    'tabs' => [
        // ...
        'custom_permissions' => true,
    ],
],

'custom_permissions' => ['videocore_access', 'videocore_manage'],
```

4. Run `php artisan videocore:doctor`. It checks the Shield settings, the admin driver and the connection.

If the panel sends a Content-Security-Policy, the upload page needs `frame-src` for the VideoCore origin, and
the poster thumbnails need `img-src` for the storage host the poster redirect points to.

## Pages

| Page | URL (panel path `admin`) | Permission |
|------|---------------------------|------------|
| Library | `/admin/videocore` | `videocore_access`; archive, delete, reprocess and "Sync now" need `videocore_manage` |
| Video | `/admin/videocore/videos/{id}` (not in the navigation) | `videocore_access`; every change needs `videocore_manage` |
| Upload | `/admin/videocore/upload` | `videocore_manage` |
| Analytics | `/admin/videocore/analytics` | `videocore_access` |
| Connection | `/admin/videocore/connection` | `videocore_access`; "Check again" and the doctor need `videocore_manage` |

How they stay safe:

- Every page answers 403 without `videocore_access`, on the first load and on every Livewire request.
- Hidden actions can still be called by name, so every change checks `videocore_manage` again inside the action,
  finds the video again in the current account's mirror (a row of another account never matches) and then calls
  the shared services, which check the permission once more and write through the API. The mirror only ever
  holds what the API answered.
- The library table queries only the current account's mirror rows; while the account is unknown it is empty.
- The video page keeps only the video id, locked against changes from the browser, and reads the video live from
  the API on each request (the mirror is the read-only fallback when the API is down).
- The upload page frames the hosted widget from script. The widget URL carries a one-time redemption code; the
  script fetches it from the ticket endpoint and sets it as the iframe src, so it never enters Livewire state or
  server-rendered HTML. The page accepts the widget's messages only from the ticket's VideoCore origin and the
  widget's own window, then opens the uploaded video's page.
- Charts are Filament chart widgets (Chart.js as bundled by Filament); nothing is loaded from a CDN.
- The doctor asks the live server, so the Connection page runs it only from its action.

"Used in" links point at the shop's resource pages (`videocore.admin.filament.resources`, class names as
strings):

```php
'admin' => [
    'filament' => [
        'resources' => [
            'webinar' => 'App\\Filament\\Resources\\Webinars\\WebinarResource', // edit, parts, parts.elements
            'post' => 'App\\Filament\\Resources\\Posts\\PostResource',          // edit
            'product' => 'App\\Filament\\Resources\\Products\\ProductResource',  // edit
        ],
    ],
],
```

A webinar links to its `edit` page, a part to its webinar's `parts` page and an element to its part's
`parts.elements` page. A class or page the shop does not have yields no link.

## The video field

`Core45\VideoCore\Filament\Forms\VideoCoreField` is a `TextInput` with a "Choose from library" button. Its
modal searches the library (title and state, ten per page, poster thumbnails) or takes a pasted URL (YouTube,
Vimeo, any https address). Choosing fills the field; nothing else in the form changes.

- It saves one URL string: a VideoCore URL in canonical form (signature parameters removed), any other URL
  unchanged, `null` when the field is empty.
- It validates on the server: a valid URL of at most 1000 characters, and the attachment rules
  ([attachment.md](attachment.md)): an unknown, deleted, failed or archived VideoCore video is refused.
- `->lesson()` for webinars, parts and elements; `->public()` (the default) for posts and products, where a
  protected video is refused.
- It takes any state path, so Astrotomic names (`$tab->makeName('iframe')`, that is `pl.iframe`) and fields
  inside action forms work as they are.

Replace the existing `iframe` and `video` inputs. They use `->url()` today; the field does that itself.

### Webinar form (`WebinarForm`)

```php
use Core45\VideoCore\Filament\Forms\VideoCoreField;

TranslatableTabs::make()
    ->localeTabSchema(fn (TranslatableTab $tab) => [
        // ... name, slug, excerpt, description ...
        VideoCoreField::make($tab->makeName('iframe'))
            ->label(__('Iframe URL'))
            ->lesson()
            ->columnSpanFull(),
    ]),
```

Then, on the edit and create pages (`EditWebinar`, `CreateWebinar`), make the attached videos playable on the
shop and refresh "used in":

```php
use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Filament\Forms\VideoCoreField;
use Core45\VideoCore\Library\ContentType;

protected function afterSave(): void // afterCreate() on the create page
{
    VideoCoreField::afterStored($this->data, 'iframe', AttachmentContext::forType(ContentType::Webinar, $this->record->getKey()));
}
```

`afterStored()` reads `$data[$locale]['iframe']` for every locale of `translatable.locales`, adds a missing
embed rule for each configured shop origin and never throws. Each failed outcome carries a `message` to show as
a warning; the content is already saved.

### Part and element forms (`WebinarPartForm`, `WebinarPartElementForm`)

```php
VideoCoreField::make($tab->makeName('iframe'))
    ->label(__('Iframe URL'))
    ->lesson()
    ->columnSpanFull(),
```

### Inline action forms (`ManageWebinarParts`, `ManageWebinarPartElements`)

The edit action of the parts and elements pages has its own schema and saves the translations by hand. Use the
field there too; `$data[$locale]['iframe']` already holds the canonical value (or `null`) when the action runs,
so the saving code stays as it is. Add the `afterStored()` call after the loop:

```php
Action::make('edit')
    // ...
    ->schema([
        // ...
        TranslatableTabs::make()
            ->localeTabSchema(fn (TranslatableTab $tab) => [
                // ... name, slug, excerpt, description ...
                VideoCoreField::make($tab->makeName('iframe'))
                    ->label(__('Iframe URL'))
                    ->lesson()
                    ->columnSpanFull(),
            ]),
    ])
    ->action(function (WebinarPart $record, array $data): void {
        // ... the existing updateOrCreate loop over config('translatable.locales') ...
        //     'iframe' => $data[$locale]['iframe'] ?? null,

        VideoCoreField::afterStored($data, 'iframe', AttachmentContext::forType(ContentType::WebinarPart, $record->getKey()));
    }),
```

The library modal opens on top of the edit modal and returns to it. For elements use
`ContentType::WebinarPartElement`.

### Posts and products

```php
VideoCoreField::make($tab->makeName('video'))
    ->label(__('Video URL'))
    ->public(),
```

with `VideoCoreField::afterStored($this->data, 'video', AttachmentContext::forType(ContentType::Post, $this->record->getKey()))`
(or `ContentType::Product`) after saving.

## Without Filament

Nothing outside `Core45\VideoCore\Filament` uses a Filament class (an architecture test keeps it so), and the
service provider never loads the plugin, so shops without Filament (the Blade admin, or no admin) are unaffected.
