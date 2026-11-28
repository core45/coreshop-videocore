<?php

declare(strict_types=1);

namespace Core45\VideoCore\Embed;

use Closure;
use Core45\VideoCore\Support\Uuid;
use LogicException;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * Signs embed links for VideoCore videos that require a signed embed.
 *
 * The payload is `v1`, video id, canonical origin, expiry and canonical viewer address (empty
 * when not bound), joined by a newline, signed with HMAC-SHA256 keyed with the secret exactly as
 * issued. Every input is validated and refused, never repaired. The secret is held only inside a
 * closure and is never exposed by an accessor, debug output, serialisation or exception.
 */
final readonly class EmbedSigner
{
    public const int DEFAULT_LIFETIME_SECONDS = 300;

    public const int MAX_LIFETIME_SECONDS = 300;

    private const string VERSION = 'v1';

    private Closure $secret;

    private Closure $clock;

    /**
     * @param  ClockInterface|Closure():int|null  $clock  a PSR clock, or a closure returning Unix seconds
     */
    public function __construct(#[SensitiveParameter] string $secret, ClockInterface|Closure|null $clock = null)
    {
        throw_if($secret === '', InvalidEmbedInputException::class, 'The embed signing secret is not configured.');

        $this->secret = static fn (): string => $secret;
        $this->clock = match (true) {
            $clock instanceof ClockInterface => static fn (): int => $clock->now()->getTimestamp(),
            $clock instanceof Closure => static fn (): int => (int) $clock(),
            default => time(...),
        };
    }

    /**
     * @throws InvalidEmbedInputException
     */
    public function sign(
        string $videoId,
        string $origin,
        ?string $visitorAddress = null,
        int $lifetimeSeconds = self::DEFAULT_LIFETIME_SECONDS,
    ): SignedEmbed {
        throw_if(! Uuid::isCanonical($videoId), InvalidEmbedInputException::class, 'The video id must be a canonical lower-case UUID.');

        throw_unless(EmbedOrigin::isCanonical($origin), InvalidEmbedInputException::class, 'The origin must be a canonical https origin (lower-case host, no path, no trailing slash, default port omitted).');

        throw_if($lifetimeSeconds < 1 || $lifetimeSeconds > self::MAX_LIFETIME_SECONDS, InvalidEmbedInputException::class, 'The lifetime must be between 1 and '.self::MAX_LIFETIME_SECONDS.' seconds.');

        $address = null;

        if ($visitorAddress !== null) {
            $address = self::canonicalAddress($visitorAddress);

            throw_if($address === null, InvalidEmbedInputException::class, 'The visitor address is not a valid IP address.');
        }

        $expires = ($this->clock)() + $lifetimeSeconds;

        return new SignedEmbed(
            expires: $expires,
            signature: hash_hmac('sha256', self::payload($videoId, $origin, $expires, $address), ($this->secret)()),
            boundToAddress: $address !== null,
        );
    }

    /**
     * The exact text a signature covers.
     */
    public static function payload(string $videoId, string $origin, int $expires, ?string $canonicalAddress): string
    {
        return implode("\n", [self::VERSION, $videoId, $origin, (string) $expires, $canonicalAddress ?? '']);
    }

    /**
     * Canonical text form of an address (compressed lower-case IPv6, IPv4-mapped prefix stripped), or null.
     */
    public static function canonicalAddress(?string $address): ?string
    {
        if ($address === null || $address === '' || str_contains($address, '%')) {
            return null;
        }

        $packed = @inet_pton($address);

        if ($packed === false) {
            return null;
        }

        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        $canonical = inet_ntop($packed);

        return $canonical === false ? null : $canonical;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('The embed signer cannot be serialised.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        throw new LogicException('The embed signer cannot be unserialised.');
    }
}
