<?php

declare(strict_types=1);

namespace Core45\VideoCore\Embed;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Enums\SignMode;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;

/**
 * Picks how a lesson embed is signed (config `videocore.sign.mode`) and returns the same
 * {@see SignedEmbed} either way.
 *
 * - `local`: signs with the account secret held in `videocore.embed_secret` ({@see EmbedSigner}).
 * - `server`: asks VideoCore (POST /videos/{id}/signed-embed); the shop holds no secret.
 * - `auto` (default): `local` when a secret is configured, `server` otherwise.
 *
 * It never falls back from one way to the other: a failure of the chosen way is the caller's to report.
 * Nothing here stores, caches or logs a signature or a signed URL.
 */
final readonly class EmbedSigning
{
    public const int LIFETIME_SECONDS = EmbedSigner::DEFAULT_LIFETIME_SECONDS;

    public function __construct(private VideoCoreApi $api) {}

    /**
     * The mode named by the configuration; an unknown value counts as `auto`.
     */
    public function configuredMode(): SignMode
    {
        return SignMode::fromConfig(config('videocore.sign.mode'));
    }

    /**
     * The way a signature is made now: Local, Server, or null when `local` is chosen without a secret.
     */
    public function effectiveMode(): ?SignMode
    {
        $hasSecret = $this->secret() !== null;

        return match ($this->configuredMode()) {
            SignMode::Server => SignMode::Server,
            SignMode::Local => $hasSecret ? SignMode::Local : null,
            SignMode::Auto => $hasSecret ? SignMode::Local : SignMode::Server,
        };
    }

    /**
     * Whether the lesson player offers protection level 2. Without a secret and without an explicit
     * `server` mode a shop stays on level 1 (plain iframe), so a shop that never asked for signing
     * does not start calling the API.
     */
    public function isOffered(): bool
    {
        return $this->configuredMode() === SignMode::Server || $this->secret() !== null;
    }

    /**
     * @throws InvalidEmbedInputException in local mode, when the signer refuses its input
     * @throws VideoCoreException in server mode, when VideoCore cannot be reached or refuses
     */
    public function sign(string $videoId, string $origin, ?string $visitorAddress): SignedEmbed
    {
        $secret = $this->secret();

        if ($this->effectiveMode() === SignMode::Local && $secret !== null) {
            return new EmbedSigner($secret, static fn (): int => now()->getTimestamp())
                ->sign($videoId, $origin, $visitorAddress, self::LIFETIME_SECONDS);
        }

        $signed = $this->api->signEmbed($videoId, $origin, $visitorAddress);

        return $this->fromServerUrl($signed->embedUrl, $visitorAddress !== null, $signed->addressBound);
    }

    private function secret(): ?string
    {
        $secret = config('videocore.embed_secret');

        return is_string($secret) && trim($secret) !== '' ? $secret : null;
    }

    /**
     * Reads `vc_exp`, `vc_sig` and `vc_ip` from the URL VideoCore returned. Anything else is refused,
     * including a signature that is not address-bound when the shop asked for one.
     */
    private function fromServerUrl(string $embedUrl, bool $addressRequested, bool $addressBound): SignedEmbed
    {
        parse_str((string) parse_url($embedUrl, PHP_URL_QUERY), $query);

        $expires = $query['vc_exp'] ?? null;
        $signature = $query['vc_sig'] ?? null;
        $valid = is_string($expires) && ctype_digit($expires)
            && is_string($signature) && preg_match('/^[0-9a-f]{64}$/', $signature) === 1
            && ($query['vc_ip'] ?? null) === ($addressBound ? '1' : null)
            && (! $addressRequested || $addressBound);

        throw_unless($valid, VideoCoreApiException::class, status: 200, reason: Reason::UnrecognisedResponse, message: 'VideoCore answered with a signed embed that does not match the API contract.');

        return new SignedEmbed((int) $expires, $signature, $addressBound);
    }
}
