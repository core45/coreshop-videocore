---
name: videocore-development
description: "Wire and use core45/coreshop-videocore in a CoreShop shop: VideoCoreField in Filament forms, the x-videocore player component, videocore_access and videocore_manage permissions, the videocore:doctor, sync, adopt and permissions commands, and testing with FakeVideoCoreApi."
---

# VideoCore development (core45/coreshop-videocore)

Activate when adding or changing video fields, lesson or public players, VideoCore permissions, sync or the connection setup. Full docs are in the package `docs/` folder (`configuration.md`, `filament.md`, `player.md`, `attachment.md`, `library.md`, `uploads.md`, `video-page.md`, `analytics.md`, `sync.md`, `webhooks.md`, `client.md`, `server-side-signing.md`, `rollout.md`, `rollback.md`).

## Install and wire

1. `composer require core45/coreshop-videocore:^1.0` (auto-discovered).
2. Set `VIDEOCORE_URL`, `VIDEOCORE_API_KEY`, optionally `VIDEOCORE_EMBED_SECRET` and `VIDEOCORE_ORIGINS`. Publish config only if needed: `php artisan vendor:publish --tag=videocore-config`. A published config is merged one level deep, so list whole sub-arrays you override.
3. `php artisan migrate` installs the permissions `videocore_access` and `videocore_manage` through `videocore.permissions.driver` (`auto`, `coreshop9`, `spatie`, `none`; with `none` define both abilities yourself with `Gate::define`).
4. Filament 5 panel: register `Core45\VideoCore\Filament\VideoCorePlugin::make()` in the panel `->plugins([...])` (optional `->navigationGroup()`, `->navigationSort()`). With Filament Shield, add both permissions to `custom_permissions` in `config/filament-shield.php` and enable the custom permissions tab, or a role save removes them.
5. The scheduler must run (`schedule:run` every minute); it keeps the local mirror of videos fresh.

## VideoCoreField (Filament forms)

```php
use Core45\VideoCore\Filament\Forms\VideoCoreField;

VideoCoreField::make($tab->makeName('iframe'))->lesson()->columnSpanFull();   // webinar, part, element
VideoCoreField::make('video');                                                // post, product (public, default)
```

- It replaces a `->url()` TextInput and saves one URL string (VideoCore URLs in canonical form, other URLs unchanged, null when empty). Validation is server-side; a protected video is refused in public context.
- After saving, call `VideoCoreField::afterStored(array $data, string $field, AttachmentContext $context)` (for example in `afterSave()` / `afterCreate()`) with `AttachmentContext::forType(ContentType::Webinar, $this->record->getKey())`. It adds missing embed rules, never throws, and returns outcomes whose `message` you can show as a warning. Content types: `Core45\VideoCore\Library\ContentType`.
- Non-Filament Blade admin: `<x-videocore::picker name="iframe[pl]" :value="$current" context="lesson|public" ... />` (see `docs/attachment.md`).

## Player component

```blade
<x-videocore::player context="public" :url="$product->video" :title="$product->name">fallback markup</x-videocore::player>
<x-videocore::player context="lesson" :subject="$webinarPart" :title="$webinarPart->name">fallback markup</x-videocore::player>
```

- `context` is mandatory; a missing one throws `InvalidArgumentException`. A `lesson` subject must be a `Webinar`, `WebinarPart` or `WebinarPartElement`.
- Non-VideoCore URLs render only the slot. A lesson the viewer may not watch renders nothing. Lesson access is the `Core45\VideoCore\Contracts\LessonAccess` rule (default `Host\DefaultLessonAccess`, configured under `videocore.lesson_access`); bind your own to replace it.
- Level 2 protection needs `VIDEOCORE_EMBED_SECRET` (`videocore.sign.mode` `auto` or `local`) or `videocore.sign.mode` = `server`; the customer sign endpoint is `route('customer.videocore.sign')`.

## Permissions

`videocore_access` opens the Videos pages and picker; `videocore_manage` allows every change (upload, archive, delete, embed rules, "Check again", sync now). Both are checked through the Gate. Never gate package features on role names.

## Commands, in this order for a new or changed shop

1. `php artisan videocore:doctor`: checks configuration, https, reachability, key and abilities, clock, origins, embed secret, sync freshness, permissions, webhooks; exits 1 on any FAIL.
2. `php artisan videocore:permissions`: idempotent; creates the two permissions and grants them per driver (`coreshop9`: every role holding `videocore.permissions.coreshop9.reference`; `spatie`: only the roles in `videocore.permissions.spatie.roles`, empty by default). Run it after reseeding permission tables.
3. `php artisan videocore:sync` (incremental) / `--full` / `--video=<id>`; `videocore:sync-poll` refreshes processing videos.
4. `php artisan videocore:adopt`: reports existing VideoCore, Vimeo and YouTube URLs in shop content; options `--dry-run`, `--fix-urls`, `--add-rules`, `--no-sync`, `--report=<file>`, `--force`. Report first, fix only when asked; it never changes protection or deletes.
5. Optional webhooks: `videocore:webhooks:register [--rotate]`, `videocore:webhooks:status`, `videocore:webhooks:test` (key needs `webhooks:manage`; enable with `VIDEOCORE_WEBHOOKS_ENABLED` and `VIDEOCORE_WEBHOOK_SECRET`).

## Testing

```php
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Testing\FakeVideoCoreApi;

$fake = new FakeVideoCoreApi;
app()->instance(VideoCoreApi::class, $fake);
$fake->seedVideo(['title' => 'Lesson 1']);
$fake->failNextAsUnavailable();
$fake->assertCalled('listVideos');
```

Other helpers: `seedAccount()`, `seedRule()`, `withSigningSecret()`, `failNextWithReason()`, `failNextAsNotConfigured()`, `calls()`, `assertNotCalled()`, `assertNothingCalled()`. For analytics bind `Core45\VideoCore\Testing\FakeVideoCoreAnalyticsApi` to `Contracts\VideoCoreAnalyticsApi`. The fakes keep the API contract's rules (404 for unknown ids, tombstones, `already_archived`). Never hit a real VideoCore server in tests.
