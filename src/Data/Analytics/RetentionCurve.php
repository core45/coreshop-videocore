<?php

declare(strict_types=1);

namespace Core45\VideoCore\Data\Analytics;

/**
 * The retention curve of one video: 100 points, point i is the percentage of captured views that
 * played the slice from i % to i + 1 % of the video.
 */
final readonly class RetentionCurve
{
    /**
     * @param  list<float>  $points
     */
    public function __construct(
        public string $videoId,
        public ?string $title,
        public int $capturedViews,
        public array $points,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        /** @var list<float|int> $points */
        $points = $data['points'];

        return new self(
            videoId: (string) $data['video_id'],
            title: Figure::nullableString($data['title'] ?? null),
            capturedViews: (int) $data['captured_views'],
            points: array_map(static fn (float|int $point): float => (float) $point, $points),
        );
    }
}
