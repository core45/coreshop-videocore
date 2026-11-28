<?php

declare(strict_types=1);

namespace Core45\VideoCore\Uploads;

use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Support\StrictHttpsUrl;
use League\Uri\Exceptions\SyntaxError;
use League\Uri\Uri;

/**
 * The origin of the VideoCore server the shop is configured for, and the check that a widget URL
 * from the API really belongs to it. The page script accepts messages from exactly this origin.
 */
final class UploadWidgetOrigin
{
    /**
     * Canonical https origin of the configured VideoCore URL, or null when it is unset or not https.
     */
    public static function configured(): ?string
    {
        return self::originOf((string) config('videocore.url'));
    }

    /**
     * Whether the widget URL is an https URL on the configured VideoCore origin, under /upload-widget/.
     * Parsed strictly ({@see StrictHttpsUrl}) so PHP and a browser cannot read it differently:
     * no backslash, whitespace or control character, no userinfo, https only.
     */
    public static function isWidgetUrlOnConfiguredOrigin(string $widgetUrl): bool
    {
        $configured = self::configured();
        $uri = StrictHttpsUrl::parse($widgetUrl);

        return $configured !== null
            && $uri instanceof Uri
            && self::originOfUri($uri) === $configured
            && str_starts_with($uri->getPath(), '/upload-widget/');
    }

    private static function originOf(string $url): ?string
    {
        try {
            return self::originOfUri(Uri::new(trim($url)));
        } catch (SyntaxError) {
            return null;
        }
    }

    private static function originOfUri(Uri $uri): ?string
    {
        $scheme = $uri->getScheme();
        $host = $uri->getHost();

        if ($scheme === null || $host === null || $host === '' || $uri->getUserInfo() !== null) {
            return null;
        }

        $port = $uri->getPort();

        return EmbedOrigin::normalize(strtolower($scheme).'://'.$host.($port !== null ? ':'.$port : ''));
    }
}
