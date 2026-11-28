<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use League\Uri\Uri;

/**
 * The links of the connection pages (Blade and Filament): the VideoCore panel, and the "action" link an API
 * error may carry, shown only when it points at the configured VideoCore host.
 */
final class ConnectionLinks
{
    /**
     * The VideoCore base URL, offered as the link to the panel. Only an http(s) URL is used.
     */
    public static function panelUrl(): ?string
    {
        $url = config('videocore.url');

        if (! is_string($url) || ! preg_match('#^https?://#i', trim($url))) {
            return null;
        }

        return rtrim(trim($url), '/');
    }

    /**
     * A link the API sent with an error is shown only when it points at the configured VideoCore host, so a
     * wrong answer can never send an admin to another site. The link is parsed strictly ({@see StrictHttpsUrl}:
     * https only, no backslash, whitespace, control character or userinfo), so PHP and the browser read the same
     * host, and the parsed URL is returned, never the raw input.
     */
    public static function sameSiteUrl(?string $candidate): ?string
    {
        $panel = self::panelUrl();

        if ($candidate === null || $panel === null) {
            return null;
        }

        $uri = StrictHttpsUrl::parse($candidate);
        $candidateHost = $uri instanceof Uri ? StrictHttpsUrl::dnsHost($uri) : null;
        $panelHost = parse_url($panel, PHP_URL_HOST);

        if (! $uri instanceof Uri || $candidateHost === null || ! is_string($panelHost)) {
            return null;
        }

        return $candidateHost === rtrim(strtolower($panelHost), '.') ? $uri->toString() : null;
    }

    /**
     * Which of the four connection settings are set (never their values).
     *
     * @return array{url: bool, api_key: bool, embed_secret: bool, origins: bool}
     */
    public static function settings(): array
    {
        $isSet = static fn (mixed $value): bool => is_array($value) ? $value !== [] : is_string($value) && trim($value) !== '';

        return [
            'url' => $isSet(config('videocore.url')),
            'api_key' => $isSet(config('videocore.api_key')),
            'embed_secret' => $isSet(config('videocore.embed_secret')),
            'origins' => $isSet(config('videocore.origins')),
        ];
    }
}
