<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Webhooks;

use Core45\VideoCore\Webhooks\SignatureVerdict;
use Core45\VideoCore\Webhooks\WebhookEnvelope;
use Core45\VideoCore\Webhooks\WebhookReceiver;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Core45\VideoCore\Webhooks\WebhookSignatureVerifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * `POST {videocore.webhooks.path}`: the VideoCore webhook receiver (docs/webhooks.md).
 *
 * Outside the `web` group: no session, cookies, CSRF or auth. The checks run in this order, and every
 * answer has an empty body:
 *
 * 1. 404 while the receiver is disabled or has no secret;
 * 2. 413 when the announced or the actual body is above `videocore.webhooks.max_body_bytes`, before any
 *    hashing;
 * 3. the signature is verified (at most one HMAC per configured secret over at most the size cap);
 * 4. a request refused at step 2 or 3 counts against the per-address limit of refused requests
 *    (`videocore.webhooks.per_minute`): its own status while under the limit, a bare 429 once over it.
 *    A validly signed request never touches the limiter, so other clients behind the same proxy
 *    address can never get VideoCore's real deliveries refused (every refusal counts toward VideoCore
 *    disabling the endpoint);
 * 5. 400 for a signed body that is not a usable envelope; 200 for every accepted event (handled,
 *    ignored or a duplicate).
 *
 * The secret, the signature header and the body are never logged.
 */
final class WebhookController
{
    private const int LIMIT_DECAY_SECONDS = 60;

    public function __invoke(Request $request, WebhookReceiver $receiver, WebhookSignatureVerifier $verifier): Response
    {
        if (! WebhookSettings::active()) {
            return $this->bare(404);
        }

        $maxBytes = WebhookSettings::maxBodyBytes();
        $announced = $request->headers->get('Content-Length');

        if (is_string($announced) && ctype_digit($announced) && (int) $announced > $maxBytes) {
            return $this->refuse($request, 413, 'body_too_large');
        }

        $body = $request->getContent();

        if (strlen($body) > $maxBytes) {
            return $this->refuse($request, 413, 'body_too_large');
        }

        $verdict = $verifier->verifyRequest(
            $body,
            $request->headers->get(WebhookSignatureVerifier::TIMESTAMP_HEADER),
            $request->headers->get(WebhookSignatureVerifier::SIGNATURE_HEADER),
        );

        if ($verdict !== SignatureVerdict::Valid) {
            return $this->refuse($request, 401, $verdict->value);
        }

        $envelope = WebhookEnvelope::fromBody($body);

        if (! $envelope instanceof WebhookEnvelope) {
            Log::warning('VideoCore webhook with a valid signature but an unusable body.', ['ip' => $request->ip()]);

            return $this->bare(400);
        }

        $receiver->receive($envelope);

        return $this->bare(200);
    }

    /**
     * Answers a refused request: `$status` while the client address is under the limit of refused
     * requests (the refusal is counted and logged), a bare 429 without a log line once it is over it.
     */
    private function refuse(Request $request, int $status, string $reason): Response
    {
        $key = WebhookSettings::RATE_LIMITER.':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, WebhookSettings::perMinute())) {
            return $this->bare(429);
        }

        RateLimiter::hit($key, self::LIMIT_DECAY_SECONDS);
        Log::warning('VideoCore webhook refused.', ['reason' => $reason, 'ip' => $request->ip()]);

        return $this->bare($status);
    }

    private function bare(int $status): Response
    {
        return new Response('', $status);
    }
}
