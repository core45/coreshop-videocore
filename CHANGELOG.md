# Changelog

All notable changes to `core45/coreshop-videocore` are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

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

- Lesson access: defaults of every `lesson_access` key in code, fail closed on a missing denied column, a
  validated lesson catalogue (exact element -> part -> webinar chain, distinct lesson models), and the access
  rule runs before the player reads the stored URL.
- New doctor checks: "Lesson access" (effective settings; fails when a check is switched off while its column
  exists), "Spatie teams" and "CoreShop 9 profile".
- The upload completion and upload ticket services refuse a video id that is not a canonical UUID before any
  API call.
