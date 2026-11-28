<?php

declare(strict_types=1);

namespace Core45\VideoCore\Webhooks;

use Carbon\CarbonImmutable;
use SensitiveParameter;

/**
 * Verifies a VideoCore webhook signature exactly as the sender computes it (VideoCore
 * `app/Api/Webhooks/WebhookSignature.php`, ADR 0013):
 *
 * `VideoCore-Signature: v1=<lowercase hex hmac_sha256("{VideoCore-Timestamp}.{raw body}", secret)>`
 *
 * The key is the whole endpoint secret (`vcwh_` plus 48 hex, prefix included). The timestamp is unix
 * seconds and must lie within the tolerance of this server's clock in both directions (the sender's
 * own `verify()` uses `abs()`). The header may list several comma-separated entries; one matching
 * entry is enough, as in the sender's `verify()`. Each entry is compared whole (`v1=` included)
 * with `hash_equals`, so another scheme prefix never matches. Every configured secret is tried, so
 * the previous secret keeps working during a rotation.
 *
 * Not final, and resolved from the container by the receiver, so a test can replace it to prove that a
 * refused request (an oversized body) never reaches the hashing.
 */
class WebhookSignatureVerifier
{
    public const string SCHEME = 'v1';

    public const string SIGNATURE_HEADER = 'VideoCore-Signature';

    public const string TIMESTAMP_HEADER = 'VideoCore-Timestamp';

    /** More entries than this in one header are refused rather than hashed. */
    public const int MAX_ENTRIES = 8;

    /** `v1=` plus 64 hex characters. */
    private const int ENTRY_LENGTH = 67;

    /**
     * Verifies one request against the configured secrets, this server's clock and the configured
     * window. Costs at most one HMAC-SHA256 over the body per configured secret (two during a rotation).
     */
    public function verifyRequest(string $body, ?string $timestampHeader, #[SensitiveParameter] ?string $signatureHeader): SignatureVerdict
    {
        return self::verify(
            $body,
            $timestampHeader,
            $signatureHeader,
            WebhookSettings::secrets(),
            CarbonImmutable::now()->getTimestamp(),
            WebhookSettings::toleranceSeconds(),
        );
    }

    /**
     * @param  list<string>  $secrets
     */
    public static function verify(
        string $body,
        ?string $timestampHeader,
        #[SensitiveParameter] ?string $signatureHeader,
        #[SensitiveParameter] array $secrets,
        int $now,
        int $toleranceSeconds,
    ): SignatureVerdict {
        if ($timestampHeader === null || $timestampHeader === '' || $signatureHeader === null || $signatureHeader === '' || $secrets === []) {
            return SignatureVerdict::MissingHeader;
        }

        if (preg_match('/\A[0-9]{1,12}\z/', $timestampHeader) !== 1) {
            return SignatureVerdict::MalformedTimestamp;
        }

        $timestamp = (int) $timestampHeader;

        if (abs($now - $timestamp) > $toleranceSeconds) {
            return SignatureVerdict::OutsideTolerance;
        }

        $entries = array_map(trim(...), explode(',', $signatureHeader));

        if (count($entries) > self::MAX_ENTRIES) {
            return SignatureVerdict::MalformedSignature;
        }

        $matched = false;

        foreach ($secrets as $secret) {
            $expected = self::sign($secret, $timestamp, $body);

            foreach ($entries as $entry) {
                if (strlen($entry) === self::ENTRY_LENGTH && hash_equals($expected, $entry)) {
                    $matched = true;
                }
            }
        }

        return $matched ? SignatureVerdict::Valid : SignatureVerdict::Mismatch;
    }

    /**
     * The header value the sender would send for this secret, timestamp and body.
     */
    public static function sign(#[SensitiveParameter] string $secret, int $timestamp, string $body): string
    {
        return self::SCHEME.'='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
