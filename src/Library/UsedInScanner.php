<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

use Core45\VideoCore\Contracts\ContentEditUrl;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Host\ContentCatalogue;
use Core45\VideoCore\Host\ExtraSources;
use Core45\VideoCore\Models\VideoCoreVideo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Finds every place where the shop stores a VideoCore URL. One pass: a `LIKE '%/embed/%'` scan over the
 * translation table of every type in the content catalogue (`videocore.content`, all locales) plus the values
 * of `videocore.extra_sources`, so the query count does not depend on the number of videos. The result is cached for `videocore.library.used_in_cache_seconds`
 * (default 60) and dropped by {@see self::forget()}, which `Listeners\ForgetUsedInOnContentChange` calls
 * when a content model is saved or deleted.
 */
final readonly class UsedInScanner
{
    private const string CACHE_KEY = 'videocore.library.used_in.v2';

    private const int CHUNK = 500;

    public function __construct(private ContentEditUrl $editUrls) {}

    /**
     * @return array<string, list<UsedInReference>> references keyed by video id
     */
    public function map(): array
    {
        $seconds = max(0, (int) config('videocore.library.used_in_cache_seconds', 60));

        /** @var list<array{video_id: string, type: string, content_id: int|null, locale: string|null, title: string}> $rows */
        $rows = $seconds > 0
            ? Cache::remember(self::CACHE_KEY, $seconds, fn (): array => $this->scan())
            : $this->scan();

        $map = [];

        foreach ($rows as $row) {
            $type = ContentType::from($row['type']);
            $map[$row['video_id']][] = new UsedInReference(
                $row['video_id'],
                $type,
                $row['content_id'],
                $row['locale'],
                $row['title'],
                $this->editUrl($type, $row['content_id']),
            );
        }

        return $map;
    }

    /**
     * @return list<UsedInReference>
     */
    public function referencesFor(string $videoId): array
    {
        return $this->map()[$videoId] ?? [];
    }

    /**
     * The shape the video page's `Videos\UsedInReferences` seam reads: a label, the host edit URL and
     * whether the content is public.
     *
     * @return list<array{label: string, url: string|null, isPublic: bool}>
     */
    public function forVideo(string $videoId): array
    {
        return array_map(static fn (UsedInReference $reference): array => [
            'label' => $reference->title,
            'url' => $reference->editUrl,
            'isPublic' => $reference->isPublicContext(),
        ], $this->referencesFor($videoId));
    }

    /**
     * Videos that content refers to but cannot play: missing from the mirror, or deleted, failed or
     * archived there.
     *
     * @return list<BrokenReference>
     */
    public function brokenReferences(string $accountId): array
    {
        $map = $this->map();

        if ($map === []) {
            return [];
        }

        $found = [];

        foreach (array_chunk(array_map(strval(...), array_keys($map)), self::CHUNK) as $ids) {
            foreach (VideoCoreVideo::query()->forAccount($accountId)->whereIn('video_id', $ids)->get(['video_id', 'state', 'deleted_at_remote']) as $video) {
                $found[$video->video_id] = $video;
            }
        }

        $broken = [];

        foreach ($map as $videoId => $references) {
            $video = $found[(string) $videoId] ?? null;

            if ($video === null) {
                $broken[] = new BrokenReference((string) $videoId, BrokenReference::MISSING, $references);
            } elseif ($video->isTombstone() || in_array($video->state, [VideoState::Deleted, VideoState::Failed, VideoState::Archived], true)) {
                $broken[] = new BrokenReference((string) $videoId, $video->isTombstone() ? VideoState::Deleted->value : $video->state_code, $references);
            }
        }

        return $broken;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return list<array{video_id: string, type: string, content_id: int|null, locale: string|null, title: string}>
     */
    private function scan(): array
    {
        $baseUrl = config('videocore.url');

        if (! is_string($baseUrl) || trim($baseUrl) === '') {
            return [];
        }

        $rows = [];

        foreach (ContentType::stored() as $type) {
            $definition = ContentCatalogue::require($type);
            $foreignKey = $definition->foreignKey;
            $urlColumn = $definition->urlColumn;
            $titleColumn = $definition->titleColumn;
            $localeColumn = $definition->localeColumn;

            $translations = DB::table($definition->translationTable)
                ->where($urlColumn, 'like', '%/embed/%')
                ->get([$foreignKey, $localeColumn, $urlColumn, $titleColumn]);

            foreach ($translations as $translation) {
                $contentId = (int) $translation->{$foreignKey};
                $title = trim((string) $translation->{$titleColumn});

                foreach (VideoCoreUrl::extractVideoIds((string) $translation->{$urlColumn}, $baseUrl) as $videoId) {
                    $rows[] = [
                        'video_id' => $videoId,
                        'type' => $type->value,
                        'content_id' => $contentId,
                        'locale' => (string) $translation->{$localeColumn},
                        'title' => $title !== '' ? $title : '#'.$contentId,
                    ];
                }
            }
        }

        foreach (ExtraSources::values() as $source) {
            foreach (VideoCoreUrl::extractVideoIds($source['value'], $baseUrl) as $videoId) {
                $rows[] = [
                    'video_id' => $videoId,
                    'type' => ContentType::Promo->value,
                    'content_id' => null,
                    'locale' => null,
                    'title' => $source['label'],
                ];
            }
        }

        return $rows;
    }

    private function editUrl(ContentType $type, ?int $contentId): ?string
    {
        return $contentId === null ? null : $this->editUrls->for($type, $contentId);
    }
}
