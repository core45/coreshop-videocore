# Attaching a video to shop content

`Core45\VideoCore\Attachment\VideoAttachment` is the only code that decides what may be stored in a shop
video field (`iframe` of webinars, parts and elements; `video` of posts and products; the promo URL). The
picker component and the validation rule are thin layers on top of it.

## The rules

`normalize($value, $context)` reads the local mirror (never the API) for the current account
(`Library\CurrentAccount`) and answers one of:

- **Empty value**: allowed, the field is cleared.
- **A VideoCore URL** (the configured host, `/embed/<id>`): stored in canonical form, every `vc_*` parameter
  and any `&amp;` encoding removed, so a signed URL is never stored. Then:
  - id not in the mirror for this account: refused, "run a sync";
  - deleted: refused; failed or archived: refused with a specific message; state not recognised: refused;
  - uploading, validating, queued or processing: allowed with a warning (it plays when ready);
  - a **protected** video (`require_signed_embed`) in a **public** context (product, post, promo page):
    refused. A protected video plays only on lesson pages; public content needs a separate public video.
    Lesson context (webinar, part, element) accepts both.
- **Anything else** (YouTube, Vimeo, other https URLs, another host's look-alike): returned unchanged and
  marked `External`; the host's own validation keeps applying. This code never rewrites or rejects it.

Attaching never switches protection on or off.

`ensurePlayable($videoId)` lists the video's embed rules and adds one (path mode off) for every origin in
`config('videocore.origins')` that has none. An existing rule is never changed, widened or replaced. A
missing `videos:write` ability and every other API refusal become a translated message in `EnsureResult`;
its own failures never escape; any other `Throwable` is reported and returned as a failed result. `afterStored($batch)` calls it for each attached video and drops the "used in" cache (`UsedInScanner::forget()`); call it after the host saved or cleared the fields. It never throws: any `Throwable` (a malformed API answer, a client guard, a database or cache error) is reported through the application exception handler without context and becomes a failed `EnsureResult` with the "could not check" message, so the save stands and the host shows a warning. A cache error on the cache drop is only reported.

A locale value that is neither a string nor null (for example `iframe[pl][]=x`) is refused for that locale (`Refused`, message `videocore::attachment.input.invalid_type`); `AttachableVideo` fails it the same way, so host rules should carry `string` too. It never clears the stored value.

## In a host form request

```php
use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Rules\AttachableVideo;

'video' => ['nullable', 'array'],
'video.*' => ['nullable', 'string', new AttachableVideo(AttachmentContext::forType(ContentType::Product))],
```

The rule produces one error per locale (`video.pl`). It only refuses; it does not rewrite the value.

## In a host write path

```php
$attachment = resolve(VideoAttachment::class);
$batch = $attachment->normalizeLocales($request->input('iframe', []), AttachmentContext::forType(ContentType::Webinar, $webinar->id));

abort_if($batch->hasErrors(), 422);                 // or return the messages from $batch->errors()
$request->merge(['iframe' => $batch->values()]);    // canonical values, before prepareData()

// ... save the model ...
$outcomes = $attachment->afterStored($batch);       // adds missing embed rules, forgets the used-in cache
```

`$batch->warnings()` holds the "still processing" notes per locale; `$outcomes[$videoId]->message` explains
a failed rule update (show it as a notice; the content is already saved).

## The picker

`<x-videocore::picker name="iframe[pl]" :value="$current" context="lesson|public" :id="..." :label="..."
:required="true" :multiline="true" />` renders a normal `<input type="text">` (or `<textarea>` with
`multiline`) with the same field name, so the form posts exactly as before. For a user with
`videocore_access` and JavaScript it adds a "Choose from library" button that opens one shared Bootstrap 4
modal (searchable, paginated list from the mirror via `admin.videocore.picker.search`, with a "Paste a URL"
tab for YouTube and Vimeo). Rows the context forbids are disabled with the reason. Choosing a video writes
its canonical embed URL into the field and shows a summary (title, state, link to the video page); a
VideoCore URL already in the field gets its summary on page load, and a deleted or unknown video a warning.

**Without JavaScript** the button stays hidden and the field is the plain input or textarea; the server-side
summary and warning still render, and the rules above still apply on save.

`admin.videocore.picker.search` (GET JSON, `videocore_access`) takes `q`, `state`, `page`, `context`
(`lesson` or `public`) or `video=<id>` for one video. It reads the mirror only and returns no signed URL
and no poster URL (thumbnails go through `admin.videocore.library.poster`).
