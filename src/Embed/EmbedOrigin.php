<?php

declare(strict_types=1);

namespace Core45\VideoCore\Embed;

use Illuminate\Http\Request;
use League\Uri\Exceptions\SyntaxError;
use League\Uri\Uri;
use Throwable;

/**
 * Canonical website origins, produced the same way VideoCore's own origin normaliser does:
 * lower-case `https://host[:port]`, IDN host in punycode, no trailing dot, default port omitted,
 * no path, credentials, query or fragment. Only https is accepted.
 */
final class EmbedOrigin
{
    private const int MIN_PORT = 1;

    private const int MAX_PORT = 65535;

    private const int DEFAULT_PORT = 443;

    /**
     * Canonicalise an origin (a bare trailing slash is tolerated), or null when it is not a usable one.
     */
    public static function normalize(string $value): ?string
    {
        try {
            $uri = Uri::new(trim($value));
        } catch (SyntaxError) {
            return null;
        }

        $host = $uri->getHost();
        $path = $uri->getPath();
        $port = $uri->getPort();

        $unusable = $uri->getScheme() !== 'https'
            || $uri->getUserInfo() !== null
            || $uri->getQuery() !== null
            || $uri->getFragment() !== null
            || ($path !== '' && $path !== '/')
            || $host === null
            || $host === ''
            || str_contains($host, '*')
            || ($port !== null && ($port < self::MIN_PORT || $port > self::MAX_PORT));

        if ($unusable) {
            return null;
        }

        $host = rtrim(strtolower($host), '.');

        if ($host === '') {
            return null;
        }

        return $port === null || $port === self::DEFAULT_PORT
            ? 'https://'.$host
            : 'https://'.$host.':'.$port;
    }

    /**
     * Whether the value is already exactly in canonical form.
     */
    public static function isCanonical(string $value): bool
    {
        return self::normalize($value) === $value;
    }

    /**
     * The origin the visitor's browser is on, as Laravel reports it after trusted-proxy handling.
     */
    public static function fromRequest(Request $request): ?string
    {
        try {
            return self::normalize($request->getSchemeAndHttpHost());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Whether the origin is canonical and one of the configured origins (compared after normalising both).
     *
     * @param  array<array-key, mixed>  $configuredOrigins
     */
    public static function isAllowed(string $origin, array $configuredOrigins): bool
    {
        if (! self::isCanonical($origin)) {
            return false;
        }

        return array_any($configuredOrigins, fn ($configured): bool => is_string($configured) && self::normalize($configured) === $origin);
    }
}
