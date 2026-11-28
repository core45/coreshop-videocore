<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use Core45\VideoCore\Library\UsedInReference;

/**
 * Everything `videocore:adopt` found, before any fix is applied.
 */
final readonly class AdoptionReport
{
    /**
     * @param  list<VideoEntry>  $videos
     * @param  list<StoredUrl>  $otherVideos  Vimeo and YouTube URLs still in use
     * @param  list<StoredUrl>  $nonCanonical  VideoCore URLs not in canonical form
     * @param  list<MissingRules>  $missingRules
     * @param  list<StoredUrl>  $foreignHost  VideoCore-shaped embed links on a host other than `videocore.url`
     * @param  list<StoredUrl>  $invalidEmbeds  links on the `videocore.url` host that are not a valid embed address
     */
    public function __construct(
        public array $videos,
        public array $otherVideos,
        public array $nonCanonical,
        public array $missingRules,
        public array $foreignHost = [],
        public array $invalidEmbeds = [],
    ) {}

    /**
     * @return array<string, int>
     */
    public function bucketCounts(): array
    {
        $counts = [];

        foreach (VideoBucket::cases() as $bucket) {
            $counts[$bucket->value] = count(array_filter($this->videos, static fn (VideoEntry $video): bool => $video->bucket === $bucket));
        }

        return $counts;
    }

    /**
     * @return list<VideoEntry>
     */
    public function bothContexts(): array
    {
        return array_values(array_filter($this->videos, static fn (VideoEntry $video): bool => $video->isUsedInBothContexts()));
    }

    /**
     * @return list<VideoEntry>
     */
    public function protectedOnPublic(): array
    {
        return array_values(array_filter($this->videos, static fn (VideoEntry $video): bool => $video->isProtectedOnPublicContent()));
    }

    /**
     * @return list<VideoEntry>
     */
    public function unknownVideos(): array
    {
        return array_values(array_filter($this->videos, static fn (VideoEntry $video): bool => $video->bucket === VideoBucket::Unknown));
    }

    public function errorCount(): int
    {
        return count(array_filter($this->videos, static fn (VideoEntry $video): bool => $video->bucket->severity() === Severity::Error || $video->isProtectedOnPublicContent()))
            + count($this->foreignHost)
            + count($this->invalidEmbeds);
    }

    /**
     * Every finding as a flat row, for the CSV and JSON files.
     *
     * @return list<array{section: string, severity: string, video_id: string, status: string, content_type: string, content_id: string, locale: string, title: string, audience: string, url: string, detail: string}>
     */
    public function rows(): array
    {
        $rows = [];

        foreach ($this->videos as $video) {
            foreach ($video->references as $reference) {
                $rows[] = $this->row('reference', $video->bucket->severity(), $video->videoId, $video->bucket->value, $reference, $video->urlOf($reference), $video->isProtected ? 'protected' : 'public');
            }

            if ($video->isUsedInBothContexts()) {
                $rows[] = $this->row('both_contexts', Severity::Warning, $video->videoId, $video->bucket->value, null, '', (string) $video->title);
            }

            if ($video->isProtectedOnPublicContent()) {
                $rows[] = $this->row('protected_on_public', Severity::Error, $video->videoId, $video->bucket->value, null, '', (string) $video->title);
            }
        }

        foreach ($this->foreignHost as $url) {
            $rows[] = $this->row('foreign_host', Severity::Error, '', (string) $url->foreignHost, $url, $url->url, (string) $url->foreignHost);
        }

        foreach ($this->invalidEmbeds as $url) {
            $rows[] = $this->row('invalid_embed', Severity::Error, '', '', $url, $url->url, '');
        }

        foreach ($this->otherVideos as $url) {
            $rows[] = $this->row('other_video', Severity::Info, '', (string) $url->vendor, $url, $url->url, '');
        }

        foreach ($this->nonCanonical as $url) {
            $rows[] = $this->row('non_canonical', Severity::Warning, (string) $url->videoId, '', $url, $url->url, implode(',', $url->reasons));
        }

        foreach ($this->missingRules as $missing) {
            $rows[] = $this->row('missing_rules', Severity::Warning, $missing->videoId, '', null, '', implode(',', $missing->origins));
        }

        return $rows;
    }

    /**
     * @return array{section: string, severity: string, video_id: string, status: string, content_type: string, content_id: string, locale: string, title: string, audience: string, url: string, detail: string}
     */
    private function row(string $section, Severity $severity, string $videoId, string $status, UsedInReference|StoredUrl|null $at, string $url, string $detail): array
    {
        $audience = '';
        $contentId = '';
        $locale = '';
        $title = '';
        $type = '';

        if ($at instanceof UsedInReference || $at instanceof StoredUrl) {
            $audience = $at->type->isLessonContext() ? 'lesson' : 'public';
            $contentId = (string) ($at->contentId ?? '');
            $locale = (string) ($at->locale ?? '');
            $title = $at->title;
            $type = $at->type->value;
        }

        return [
            'section' => $section,
            'severity' => $severity->value,
            'video_id' => $videoId,
            'status' => $status,
            'content_type' => $type,
            'content_id' => $contentId,
            'locale' => $locale,
            'title' => $title,
            'audience' => $audience,
            'url' => $url,
            'detail' => $detail,
        ];
    }
}
