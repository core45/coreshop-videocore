# Changelog

All notable changes to `core45/coreshop-videocore` are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [1.1.1] - 2026-12-18

### Fixed

- The `videocore-development` Boost skill's `description` is now quoted. Its unquoted colon made the
  frontmatter invalid YAML, so `php artisan boost:install` skipped the skill with "A colon cannot be used in an
  unquoted mapping value". A unit test now parses every shipped skill's frontmatter.

## [1.1.0] - 2026-12-07

### Added

- Laravel Boost support: `resources/boost/guidelines/core.blade.php` and the `videocore-development` skill ship with the package, so `php artisan boost:install` offers them in a shop.

### Changed

- The package is on Packagist: the README install step no longer needs a `vcs` repository entry.

## [1.0.0] - 2026-11-28

First tagged release. VideoCore integration for CoreShop shops: manage videos hosted on a VideoCore platform
from the shop admin (Blade or Filament 5 driver).

### Added

- API v1 client with a contract-faithful fake (`FakeVideoCoreApi`), the connection page and `videocore:doctor`.
- Video library with poster, state, "used in" and broken-reference warnings; the video page (details, player
  options, allowed websites, protection, embed code, danger zone); the upload button and modal.
- Background sync of the local mirror (incremental, daily full, polling) and optional signed webhooks.
- Analytics dashboards and the per-video summary.
- Library picker and attachment validation for webinars, parts, elements, products and posts; `videocore:adopt`
  to report and fix content that already holds video URLs.
- Lesson and public player with two protection levels and the customer sign endpoint (local or server-side
  signing).
- Permission drivers (CoreShop 9 tables, spatie/laravel-permission, none), a content catalogue and a lesson
  access rule that are configuration, not code.
- Translations: de, en, es, fr, it, pl.

### Changed

- `composer.json` requires `laravel/framework` `^13.0` (the package uses Console, Auth, Queue, Validation, Bus and
  Foundation classes, not only the five `illuminate/*` components it listed before).
- `docs/configuration.md` is the complete reference for every key of `config/videocore.php` and every environment
  variable; `docs/architecture.md` is a layout reference.

### Upgrading from the path package

- **CoreShop 9 shops: copy the CoreShop 9 profile from `docs/configuration.md`** into the published
  `config/videocore.php`. The package defaults are generic: without the profile the sign endpoint has no
  customer gate (`player.gate` is null) and the admin routes have no `staffmember` middleware.
  `videocore:doctor` warns ("CoreShop 9 profile") while either is missing.
- The `context` attribute of `<x-videocore::player>` is required; a missing one throws. Every call must say
  `context="public"` or `context="lesson"`.
- A lesson player for a viewer the lesson access rule refuses renders nothing, also when the stored URL is not
  a VideoCore URL (before, such a URL rendered the component's slot to every viewer).
- `lesson_access.enrolment.denied_column` that is configured but missing from the enrolment table now refuses
  every enrolment (before, the check was skipped). Set it to `null` if the shop has no such column.
- Every `lesson_access` key has its default in code: a key missing from a published config means its default,
  and only an explicit `null` switches a check off.
- The spatie driver grants the two admin permissions to no role by default. List roles in
  `videocore.permissions.spatie.roles`, or assign the permissions through Filament Shield. With spatie teams
  on, only global roles are granted.
- Rolling the permission migration back uses the driver recorded at install time (table
  `videocore_install_state`). A CoreShop 9 install made before this record existed has none, so its two
  permission rows are left in place on rollback (delete them by hand); the package never deletes a
  soft-deleted row or one the shop created itself.

### Security

- The connection page's open redirect is hardened.
- A video URL VideoCore refuses is no longer saved.
- Text coming from the API is escaped in admin notifications.
- The analytics chart no longer polls.
- Lesson access: defaults of every `lesson_access` key in code, fail closed on a missing denied column, a
  validated lesson catalogue (exact element -> part -> webinar chain, distinct lesson models), and the access
  rule runs before the player reads the stored URL.
- New doctor checks: "Lesson access" (effective settings; fails when a check is switched off while its column
  exists), "Spatie teams" and "CoreShop 9 profile".
- The upload completion and upload ticket services refuse a video id that is not a canonical UUID before any
  API call.
