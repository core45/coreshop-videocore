<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Data\EmbedOptions;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Data\Video;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Models\VideoCoreVideo;

/**
 * What the video page shows about one video, built either from a live API answer or, when the API is
 * unreachable, from the local mirror row. The mirror keeps no description and no player options, so an
 * offline snapshot has `$description` and `$embed` null and `$offline` true: the page then shows saved
 * data and offers no form (a form would be filled with values nobody has read).
 */
final readonly class VideoSnapshot
{
    /**
     * @param  list<EmbedRule>  $rules
     */
    public function __construct(
        public string $id,
        public ?string $title,
        public ?string $description,
        public VideoState $state,
        public string $stateCode,
        public ?string $failureReason,
        public ?float $durationSeconds,
        public ?int $width,
        public ?int $height,
        public ?int $sourceBytes,
        public bool $hasPoster,
        public ?EmbedOptions $embed,
        public bool $requireSignedEmbed,
        public array $rules,
        public ?CarbonImmutable $createdAt,
        public CarbonImmutable $updatedAt,
        public bool $offline,
    ) {}

    public static function fromVideo(Video $video): self
    {
        return new self(
            id: $video->id,
            title: $video->title,
            description: $video->description,
            state: $video->state,
            stateCode: $video->stateCode,
            failureReason: $video->failureReason,
            durationSeconds: $video->durationSeconds,
            width: $video->width,
            height: $video->height,
            sourceBytes: $video->sourceBytes,
            hasPoster: $video->hasPoster,
            embed: $video->embed,
            requireSignedEmbed: $video->embed->requireSignedEmbed,
            rules: $video->embedRules,
            createdAt: $video->createdAt,
            updatedAt: $video->updatedAt,
            offline: false,
        );
    }

    public static function fromRow(VideoCoreVideo $row): self
    {
        $deleted = $row->isTombstone();

        return new self(
            id: $row->video_id,
            title: $row->title,
            description: null,
            state: $deleted ? VideoState::Deleted : $row->state,
            stateCode: $deleted ? VideoState::Deleted->value : $row->state_code,
            failureReason: $row->failure_reason,
            durationSeconds: $row->duration_seconds,
            width: $row->width,
            height: $row->height,
            sourceBytes: $row->source_bytes,
            hasPoster: $row->has_poster,
            embed: null,
            requireSignedEmbed: $row->require_signed_embed,
            rules: $row->rules(),
            createdAt: null,
            updatedAt: $row->remote_updated_at,
            offline: true,
        );
    }

    public function isDeleted(): bool
    {
        return $this->state === VideoState::Deleted;
    }

    /**
     * The server is still working on the video: the header refreshes itself until this turns false.
     */
    public function isTransitional(): bool
    {
        return $this->state === VideoState::Uploading || $this->state->isInProgress();
    }

    /**
     * Forms and actions are offered only for a live, not deleted video.
     */
    public function isEditable(): bool
    {
        return ! $this->offline && ! $this->isDeleted() && $this->embed instanceof EmbedOptions;
    }

    public function isFailed(): bool
    {
        return $this->state === VideoState::Failed;
    }

    public function displayTitle(): string
    {
        return $this->title !== null && $this->title !== '' ? $this->title : __('videocore::videos.untitled');
    }
}
