<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * One row of GET /analytics/engagement.
 */
final readonly class EngagementRow
{
    public function __construct(
        public string $videoId,
        public ?string $title,
        public EngagementFigures $figures,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            videoId: (string) $data['video_id'],
            title: Figure::nullableString($data['title'] ?? null),
            figures: EngagementFigures::fromArray($data),
        );
    }
}
