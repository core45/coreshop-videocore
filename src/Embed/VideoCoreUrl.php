<?php

declare(strict_types=1);

namespace Core45\VideoCore\Embed;

use Core45\VideoCore\Support\Uuid;
use League\Uri\Exceptions\SyntaxError;
use League\Uri\Uri;

/**
 * A VideoCore embed URL of the configured VideoCore host: `https://<host>/embed/<uuid>[?options]`.
 *
 * Only the video id and the player options (autoplay, mute, loop) are kept; signature parameters
 * (`vc_*`) and everything else are dropped, so a stored value can never carry a signature.
 */
final readonly class VideoCoreUrl
{
    /** Player options in their canonical order. */
    private const array OPTIONS = ['autoplay', 'mute', 'loop'];

    /**
     * @param  list<string>  $options  enabled player options, in canonical order
     */
    private function __construct(
        private string $origin,
        private string $videoId,
        private array $options,
    ) {}

    /**
     * Recognise an embed URL of the configured VideoCore host, or null for anything else.
     */
    public static function tryParse(?string $value, string $videoCoreBaseUrl): ?self
    {
        $origin = EmbedOrigin::normalize($videoCoreBaseUrl);

        if ($value === null || $origin === null) {
            return null;
        }

        try {
            $uri = Uri::new(str_replace('&amp;', '&', trim($value)));
        } catch (SyntaxError) {
            return null;
        }

        $host = $uri->getHost();
        $port = $uri->getPort();

        if ($uri->getScheme() !== 'https' || $uri->getUserInfo() !== null || $host === null || $host === '') {
            return null;
        }

        $actualOrigin = 'https://'.rtrim(strtolower($host), '.').($port === null || $port === 443 ? '' : ':'.$port);

        if ($actualOrigin !== $origin) {
            return null;
        }

        if (preg_match('#^/embed/('.Uuid::PATTERN.')$#', $uri->getPath(), $matches) !== 1) {
            return null;
        }

        return new self($origin, $matches[1], self::enabledOptions((string) $uri->getQuery()));
    }

    /**
     * Every distinct VideoCore video id found in free text, in order of first appearance.
     *
     * @return list<string>
     */
    public static function extractVideoIds(?string $text, string $videoCoreBaseUrl): array
    {
        if ($text === null || preg_match_all('#https://[^\s"\'<>\\\\)\]]+#i', $text, $matches) === 0) {
            return [];
        }

        $ids = [];

        foreach ($matches[0] as $candidate) {
            $parsed = self::tryParse(rtrim($candidate, '.,;:!?'), $videoCoreBaseUrl);

            if ($parsed instanceof VideoCoreUrl) {
                $ids[$parsed->videoId()] = true;
            }
        }

        return array_map(strval(...), array_keys($ids));
    }

    public function videoId(): string
    {
        return $this->videoId;
    }

    /**
     * The embed URL without any signature parameter: safe to store.
     */
    public function canonical(): string
    {
        return $this->build([]);
    }

    /**
     * The embed URL with the signature parameters appended, for immediate use only.
     *
     * @param  array<string, string>  $signatureParameters  usually {@see SignedEmbed::toQuery()}
     */
    public function withSignature(array $signatureParameters): string
    {
        return $this->build($signatureParameters);
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function build(array $extra): string
    {
        $query = [];

        foreach ($this->options as $option) {
            $query[$option] = '1';
        }

        $query = [...$query, ...$extra];

        return $this->origin.'/embed/'.$this->videoId.($query === [] ? '' : '?'.http_build_query($query));
    }

    /**
     * @return list<string>
     */
    private static function enabledOptions(string $query): array
    {
        $enabled = [];

        foreach (explode('&', $query) as $pair) {
            [$name, $optionValue] = array_pad(explode('=', $pair, 2), 2, '');

            if ($optionValue === '1' && in_array(urldecode($name), self::OPTIONS, true)) {
                $enabled[urldecode($name)] = true;
            }
        }

        return array_values(array_filter(self::OPTIONS, static fn (string $option): bool => isset($enabled[$option])));
    }
}
