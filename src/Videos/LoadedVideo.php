<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

/**
 * The result of loading a video for its page: a snapshot (live or from the mirror), "not found", or
 * "nothing to show" (the API failed and the mirror has no row). `$notice` carries the translated
 * reason whenever the snapshot is not live.
 */
final readonly class LoadedVideo
{
    private function __construct(
        public ?VideoSnapshot $snapshot,
        public bool $notFound,
        public ?string $notice,
    ) {}

    public static function live(VideoSnapshot $snapshot): self
    {
        return new self($snapshot, false, null);
    }

    public static function offline(VideoSnapshot $snapshot, string $notice): self
    {
        return new self($snapshot, false, $notice);
    }

    public static function notFound(): self
    {
        return new self(null, true, null);
    }

    public static function unavailable(string $notice): self
    {
        return new self(null, false, $notice);
    }
}
