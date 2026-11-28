<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use App\Models\Webinar;
use App\Models\WebinarPart;
use App\Models\WebinarPartElement;
use Core45\VideoCore\Embed\EmbedSigning;
use Core45\VideoCore\Embed\VideoCoreUrl;
use InvalidArgumentException;

/**
 * Decides what `<x-videocore::player>` renders. The caller chooses the context; nothing is guessed from the URL.
 *
 * - public: a VideoCore URL becomes a plain iframe with the canonical (never signed) URL; a protected video
 *   then fails closed inside the player, which is intended.
 * - lesson: when signing is not offered (no signing secret and `sign.mode` is not `server`) a plain iframe
 *   (level 1); otherwise a click-to-play placeholder that carries only the subject type, id and locale
 *   (level 2), and the script fetches a signed URL.
 * - anything that is not a VideoCore URL: the slot, so the host's own markup keeps working.
 */
final readonly class PlayerView
{
    public const string MODE_SLOT = 'slot';

    public const string MODE_PLAIN = 'plain';

    public const string MODE_PLACEHOLDER = 'placeholder';

    private function __construct(
        public string $mode,
        public ?string $src = null,
        public ?string $type = null,
        public ?int $id = null,
        public ?string $locale = null,
    ) {}

    public static function make(string $context, ?string $url, mixed $subject, string $locale): self
    {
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
        throw_if(! $subject instanceof Webinar && ! $subject instanceof WebinarPart && ! $subject instanceof WebinarPartElement, InvalidArgumentException::class, 'A lesson player needs a Webinar, WebinarPart or WebinarPartElement subject.');

        $embedUrl = LessonVideo::parse(LessonVideo::storedValue($subject, $locale));

        if (! $embedUrl instanceof VideoCoreUrl) {
            return new self(self::MODE_SLOT);
        }

        if (! resolve(EmbedSigning::class)->isOffered()) {
            return new self(self::MODE_PLAIN, $embedUrl->canonical());
        }

        return new self(
            self::MODE_PLACEHOLDER,
            type: LessonSubjectType::fromModel($subject)?->value,
            id: (int) $subject->getKey(),
            locale: $locale,
        );
    }
}
