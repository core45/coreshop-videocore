<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Core45\VideoCore\Library\ContentType;
use Illuminate\Support\Facades\DB;

/**
 * Reads the stored video URLs of the five content columns (every locale) and the promo config value:
 * one query per table, read only. Returns VideoCore URLs and, as information, Vimeo and YouTube URLs.
 */
final class ContentUrlScanner
{
    private const array VENDORS = [
        'vimeo' => ['vimeo.com'],
        'youtube' => ['youtube.com', 'youtu.be', 'youtube-nocookie.com'],
    ];

    /**
     * @return list<StoredUrl>
     */
    public function scan(string $baseUrl): array
    {
        $urls = [];

        foreach (ContentType::stored() as $type) {
            $foreignKey = (string) $type->foreignKey();
            $urlColumn = (string) $type->urlColumn();
            $titleColumn = (string) $type->titleColumn();

            $rows = DB::table((string) $type->translationTable())
                ->where(function ($query) use ($urlColumn): void {
                    $query->where($urlColumn, 'like', '%/embed/%')
                        ->orWhere($urlColumn, 'like', '%vimeo%')
                        ->orWhere($urlColumn, 'like', '%youtu%');
                })
                ->orderBy($foreignKey)->orderBy('locale')
                ->get([$foreignKey, 'locale', $urlColumn, $titleColumn]);

            foreach ($rows as $row) {
                $contentId = (int) $row->{$foreignKey};
                $title = trim((string) $row->{$titleColumn});

                array_push($urls, ...$this->urlsIn((string) $row->{$urlColumn}, $baseUrl, $type, $contentId, (string) $row->locale, $title !== '' ? $title : '#'.$contentId));
            }
        }

        $promo = config('coreshop.promo_free_lesson_video_url');

        if (is_string($promo)) {
            array_push($urls, ...$this->urlsIn($promo, $baseUrl, ContentType::Promo, null, null, (string) __('videocore::library.used_in.types.promo')));
        }

        return $urls;
    }

    /**
     * @return list<StoredUrl>
     */
    private function urlsIn(string $text, string $baseUrl, ContentType $type, ?int $contentId, ?string $locale, string $title): array
    {
        $urls = [];

        foreach (UrlCanonicalizer::candidates($text) as $candidate) {
            $parsed = VideoCoreUrl::tryParse($candidate, $baseUrl);

            if ($parsed instanceof VideoCoreUrl) {
                $urls[] = new StoredUrl($type, $contentId, $locale, $title, UrlCanonicalizer::redact($candidate), $parsed->videoId(), $parsed->canonical(), null, UrlCanonicalizer::reasonsFor($candidate, $parsed), $candidate);

                continue;
            }

            $foreignHost = $this->foreignHostOf($candidate, $baseUrl);

            if ($foreignHost !== null) {
                $urls[] = new StoredUrl($type, $contentId, $locale, $title, UrlCanonicalizer::redact($candidate), original: $candidate, foreignHost: $foreignHost);

                continue;
            }

            if ($this->isOnVideoCoreHost($candidate, $baseUrl)) {
                $urls[] = new StoredUrl($type, $contentId, $locale, $title, UrlCanonicalizer::redact($candidate), original: $candidate, isInvalidEmbed: true);

                continue;
            }

            $vendor = $this->vendorOf($candidate);

            if ($vendor !== null) {
                $urls[] = new StoredUrl($type, $contentId, $locale, $title, $candidate, null, null, $vendor, [], $candidate);
            }
        }

        return $urls;
    }

    /**
     * The host of $url when it is shaped like a VideoCore embed URL (`https://<host>/embed/<uuid>`) on a
     * host other than the configured one, otherwise null.
     */
    private function foreignHostOf(string $url, string $baseUrl): ?string
    {
        $host = parse_url(str_replace('&amp;', '&', trim($url)), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $origin = 'https://'.rtrim(strtolower($host), '.');

        if ($origin === EmbedOrigin::normalize($baseUrl)) {
            return null;
        }

        return VideoCoreUrl::tryParse($url, $origin) instanceof VideoCoreUrl ? substr($origin, strlen('https://')) : null;
    }

    /**
     * Whether the host of $url (lower case, without a trailing dot; port and userinfo ignored) is the host
     * of the configured VideoCore URL. Called only for links the embed parser refused.
     */
    private function isOnVideoCoreHost(string $url, string $baseUrl): bool
    {
        $host = parse_url(str_replace('&amp;', '&', trim($url)), PHP_URL_HOST);
        $videoCoreHost = parse_url((string) EmbedOrigin::normalize($baseUrl), PHP_URL_HOST);

        return is_string($host) && is_string($videoCoreHost) && $videoCoreHost !== ''
            && rtrim(strtolower($host), '.') === strtolower($videoCoreHost);
    }

    private function vendorOf(string $url): ?string
    {
        $host = parse_url(str_replace('&amp;', '&', $url), PHP_URL_HOST);

        if (! is_string($host)) {
            return null;
        }

        $host = strtolower($host);

        foreach (self::VENDORS as $vendor => $domains) {
            foreach ($domains as $domain) {
                if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                    return $vendor;
                }
            }
        }

        return null;
    }
}
