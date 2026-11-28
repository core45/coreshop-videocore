<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Models\VideoCoreVideo;

/**
 * Builds the {@see AdoptionReport}: reads content and the mirror, writes nothing.
 */
final readonly class AdoptionAnalyzer
{
    private const int CHUNK = 500;

    public function __construct(
        private UsedInScanner $usedIn,
        private ContentUrlScanner $urls,
    ) {}

    public function analyze(string $accountId, string $baseUrl): AdoptionReport
    {
        $this->usedIn->forget();

        $map = $this->usedIn->map();
        $stored = $this->urls->scan($baseUrl);

        $urlsByVideo = [];
        $otherVideos = [];
        $nonCanonical = [];
        $foreignHost = [];
        $invalidEmbeds = [];

        foreach ($stored as $url) {
            if ($url->foreignHost !== null) {
                $foreignHost[] = $url;
            } elseif ($url->isInvalidEmbed) {
                $invalidEmbeds[] = $url;
            } elseif ($url->videoId !== null) {
                $urlsByVideo[$url->videoId][$url->rowKey()] ??= $url->url;

                if (! $url->isCanonical()) {
                    $nonCanonical[] = $url;
                }
            } else {
                $otherVideos[] = $url;
            }
        }

        $mirror = VideoMirror::forAccount($accountId);
        $rows = [];

        foreach (array_chunk(array_map(strval(...), array_keys($map)), self::CHUNK) as $ids) {
            $rows += $mirror->findMany($ids);
        }

        $origins = array_values(array_filter(array_map(
            static fn (mixed $origin): ?string => is_string($origin) ? EmbedOrigin::normalize($origin) : null,
            (array) config('videocore.origins', []),
        )));

        $videos = [];
        $missing = [];

        foreach ($map as $videoId => $references) {
            $videoId = (string) $videoId;
            $row = $rows[$videoId] ?? null;
            $bucket = VideoBucket::of($row);

            $videos[] = new VideoEntry($videoId, $bucket, $row?->title, $row instanceof VideoCoreVideo && $row->require_signed_embed, $references, $urlsByVideo[$videoId] ?? []);

            if ($row instanceof VideoCoreVideo && ! $row->isTombstone() && $bucket !== VideoBucket::Archived) {
                $present = array_map(static fn (EmbedRule $rule): string => $rule->origin, $row->rules());
                $absent = array_values(array_diff($origins, $present));

                if ($absent !== []) {
                    $missing[] = new MissingRules($videoId, $row->title, $absent);
                }
            }
        }

        return new AdoptionReport($videos, $otherVideos, $nonCanonical, $missing, $foreignHost, $invalidEmbeds);
    }
}
