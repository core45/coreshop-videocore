<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

use Core45\VideoCore\Embed\VideoCoreUrl;

/**
 * Finds the VideoCore URLs inside stored text and rewrites them to {@see VideoCoreUrl::canonical()}.
 * Text that is not a VideoCore URL of the configured host is never touched.
 */
final class UrlCanonicalizer
{
    private const string CANDIDATE = '#https://[^\s"\'<>\\\\)\]]+#i';

    /**
     * @return list<array{raw: string, parsed: VideoCoreUrl}>
     */
    public static function videoCoreUrls(string $text, string $baseUrl): array
    {
        $found = [];

        foreach (self::candidates($text) as $candidate) {
            $parsed = VideoCoreUrl::tryParse($candidate, $baseUrl);

            if ($parsed instanceof VideoCoreUrl) {
                $found[] = ['raw' => $candidate, 'parsed' => $parsed];
            }
        }

        return $found;
    }

    /**
     * @return list<string> every https URL in the text, without trailing punctuation
     */
    public static function candidates(string $text): array
    {
        if (preg_match_all(self::CANDIDATE, $text, $matches) === 0) {
            return [];
        }

        return array_map(static fn (string $match): string => rtrim($match, '.,;:!?'), $matches[0]);
    }

    /**
     * @return list<string>
     */
    public static function reasonsFor(string $raw, VideoCoreUrl $parsed): array
    {
        if ($raw === $parsed->canonical()) {
            return [];
        }

        $reasons = [];

        if (str_contains($raw, '&amp;')) {
            $reasons[] = 'escaped_ampersand';
        }

        if (preg_match('/[?&;]vc_/i', $raw) === 1) {
            $reasons[] = 'signature_parameters';
        }

        return $reasons === [] ? ['other'] : $reasons;
    }

    public static function rewrite(string $text, string $baseUrl): string
    {
        return (string) preg_replace_callback(self::CANDIDATE, static function (array $match) use ($baseUrl): string {
            $core = rtrim($match[0], '.,;:!?');
            $parsed = VideoCoreUrl::tryParse($core, $baseUrl);

            if (! $parsed instanceof VideoCoreUrl) {
                return $match[0];
            }

            return $parsed->canonical().substr($match[0], strlen($core));
        }, $text);
    }

    /**
     * The URL with every `vc_*` query parameter dropped, for display.
     */
    public static function redact(string $url): string
    {
        $url = str_replace('&amp;', '&', $url);

        if (! str_contains($url, '?')) {
            return $url;
        }

        [$base, $query] = explode('?', $url, 2);
        $kept = array_filter(explode('&', $query), static fn (string $pair): bool => ! str_starts_with(strtolower($pair), 'vc_'));

        return $kept === [] ? $base : $base.'?'.implode('&', $kept);
    }
}
