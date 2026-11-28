<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use Core45\VideoCore\Contracts\LessonAccess;
use Core45\VideoCore\Embed\EmbedSigning;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * Decides what `<x-videocore::player>` renders. The caller chooses the context; nothing is guessed from the URL.
 *
 * - public: a VideoCore URL becomes a plain iframe with the canonical (never signed) URL; a protected video
 *   then fails closed inside the player, which is intended.
 * - lesson: when signing is not offered (no signing secret and `sign.mode` is not `server`) a plain iframe
 *   (level 1); otherwise a click-to-play placeholder that carries only the subject type, id and locale
 *   (level 2), and the script fetches a signed URL.
 * - lesson, for a viewer the lesson access rule ({@see LessonAccess}) refuses (or a guest): nothing at all
 *   (`none`), at either level and whatever the stored URL is. The rule runs first, before the stored value
 *   is read, so a refused viewer never gets the slot, which in a shop often holds a raw iframe of the same
 *   (or of a YouTube or Vimeo) URL. Every lesson mode carries the subject type, id and locale (the Blade root
 *   key is built from them).
 * - anything that is not a VideoCore URL: the slot, so the host's own markup keeps working (in lesson
 *   context only for a viewer the rule allows).
 *
 * The context is required: a missing one is a programming error and throws.
 */
final readonly class PlayerView
{
    public const string MODE_SLOT = 'slot';

    public const string MODE_PLAIN = 'plain';

    public const string MODE_PLACEHOLDER = 'placeholder';

    public const string MODE_NONE = 'none';

    private function __construct(
        public string $mode,
        public ?string $src = null,
        public ?string $type = null,
        public ?int $id = null,
        public ?string $locale = null,
    ) {}

    public static function make(?string $context, ?string $url, mixed $subject, string $locale): self
    {
        if ($context === null || $context === '') {
            throw new InvalidArgumentException('<x-videocore::player> needs a context attribute: context="public" or context="lesson".');
        }

        return match ($context) {
            'public' => self::forPublic($url),
            'lesson' => self::forLesson($subject, $locale),
            default => throw new InvalidArgumentException('The player context must be "public" or "lesson".'),
        };
    }

    private static function forPublic(?string $url): self
    {
        $embedUrl = LessonVideo::parse($url);

        return $embedUrl instanceof VideoCoreUrl ? new self(self::MODE_PLAIN, $embedUrl->canonical()) : new self(self::MODE_SLOT);
    }

    private static function forLesson(mixed $subject, string $locale): self
    {
        $lessonSubject = $subject instanceof Model ? LessonSubject::fromModel($subject) : null;

        if (! $subject instanceof Model || ! $lessonSubject instanceof LessonSubject) {
            throw new InvalidArgumentException('A lesson player needs a webinar, webinar part or webinar part element model of the content catalogue.');
        }

        $type = $lessonSubject->type->value;
        $id = $lessonSubject->id;
        $viewer = auth()->user();

        if (! $viewer instanceof Authenticatable || ! resolve(LessonAccess::class)->allows($viewer, $lessonSubject)) {
            return new self(self::MODE_NONE, type: $type, id: $id, locale: $locale);
        }

        $embedUrl = LessonVideo::parse(LessonVideo::storedValue($subject, $locale));

        if (! $embedUrl instanceof VideoCoreUrl) {
            return new self(self::MODE_SLOT, type: $type, id: $id, locale: $locale);
        }

        if (! resolve(EmbedSigning::class)->isOffered()) {
            return new self(self::MODE_PLAIN, $embedUrl->canonical(), $type, $id, $locale);
        }

        return new self(self::MODE_PLACEHOLDER, type: $type, id: $id, locale: $locale);
    }

    /**
     * The relative URL of the customer sign endpoint (`videocore.player.name` + `sign`), or null when the
     * route is not registered, so rendering the player script never throws.
     */
    public static function signUrl(): ?string
    {
        $name = config('videocore.player.name', 'customer.videocore.').'sign';

        return Route::has($name) ? route($name, absolute: false) : null;
    }
}
