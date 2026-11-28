<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use League\Uri\Exceptions\SyntaxError;
use League\Uri\Uri;

/**
 * Parses an https URL that came from the API strictly enough that PHP and a browser read the same host:
 * no backslash (a browser reads `\` as `/`), no whitespace or control character, no userinfo, https only,
 * and a host. Used wherever the shop sends a browser to an API-supplied URL (upload widget, poster redirect).
 */
final class StrictHttpsUrl
{
    /** A DNS host name of letters, digits and inner hyphens; IPv4 addresses match it too, IPv6 literals do not. */
    private const string DNS_NAME = '/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/';

    /**
     * The parsed URL, or null when it is not a usable https URL.
     */
    public static function parse(string $url): ?Uri
    {
        if (preg_match('/[\x5c\x00-\x20\x7f]/', $url) === 1) {
            return null;
        }

        try {
            $uri = Uri::new($url);
        } catch (SyntaxError) {
            return null;
        }

        $host = $uri->getHost();

        if ($uri->getScheme() !== 'https' || $uri->getUserInfo() !== null || $host === null || $host === '') {
            return null;
        }

        return $uri;
    }

    /**
     * The lower-case host without a trailing dot when it is a plain DNS name, otherwise null.
     */
    public static function dnsHost(Uri $uri): ?string
    {
        $host = rtrim(strtolower((string) $uri->getHost()), '.');

        return preg_match(self::DNS_NAME, $host) === 1 ? $host : null;
    }
}
