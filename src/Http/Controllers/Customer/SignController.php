<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Customer;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\LessonAccess;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Embed\EmbedSigning;
use Core45\VideoCore\Embed\InvalidEmbedInputException;
use Core45\VideoCore\Embed\VideoCoreUrl;
use Core45\VideoCore\Enums\SignMode;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Player\LessonSubject;
use Core45\VideoCore\Player\LessonSubjectType;
use Core45\VideoCore\Player\LessonVideo;
use Core45\VideoCore\Player\ServerSignThrottle;
use Core45\VideoCore\Player\SignThrottle;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers the lesson player's script with a short-lived signed embed URL (protection level 2).
 *
 * The browser names only the subject (type and id) and the locale; the video comes from the stored
 * content and the origin from the request, never from the client. The lesson access rule
 * ({@see LessonAccess}: enrolment, active flags, drip release) runs on every call, so a renewal after access was revoked is refused. Refusals and answers are `no-store`; nothing
 * that carries the signature or the secret is logged.
 *
 * Order: authentication and the optional `videocore.player.gate` ability, the per-customer throttle (every attempt counts), the input, the host access rule,
 * the stored video, whether signing is offered, the origin, then the shop-wide server-signing cap
 * ({@see ServerSignThrottle}, server mode only), then signing. A customer without access never reaches the
 * shop-wide cap, so cannot spend the budget other customers need.
 */
final class SignController
{
    public function __invoke(Request $request, EmbedSigning $signing, LessonAccess $access): JsonResponse
    {
        $gate = config('videocore.player.gate');
        abort_if(is_string($gate) && $gate !== '' && Gate::denies($gate), Response::HTTP_NOT_FOUND, '404 Not Found');

        $user = $request->user();
        $userId = $user?->getAuthIdentifier();
        abort_unless($user instanceof Authenticatable && (is_int($userId) || is_string($userId)), Response::HTTP_NOT_FOUND, '404 Not Found');

        $retryAfter = SignThrottle::hit($userId);

        if ($retryAfter !== null) {
            return $this->refuse(Response::HTTP_TOO_MANY_REQUESTS, 'throttled')->header('Retry-After', (string) $retryAfter);
        }

        /** @var array{type: string, id: int|string, locale: string} $validated */
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::enum(LessonSubjectType::class)],
            'id' => ['required', 'integer', 'min:1'],
            'locale' => ['required', 'string', 'max:20'],
        ]);

        abort_unless(LessonVideo::isSupportedLocale($validated['locale']), Response::HTTP_NOT_FOUND, '404 Not Found');

        $lessonSubject = new LessonSubject(LessonSubjectType::from($validated['type']), (int) $validated['id']);
        $subject = $lessonSubject->model();
        abort_unless($subject instanceof Model && $access->allows($user, $lessonSubject), Response::HTTP_NOT_FOUND, '404 Not Found');

        $stored = LessonVideo::storedValue($subject, $validated['locale']);

        if ($stored === null) {
            return $this->refuse(Response::HTTP_UNPROCESSABLE_ENTITY, 'no_video');
        }

        $embedUrl = LessonVideo::parse($stored);

        if (! $embedUrl instanceof VideoCoreUrl) {
            return $this->refuse(Response::HTTP_UNPROCESSABLE_ENTITY, 'not_videocore');
        }

        if (! $signing->isOffered() || ! $signing->effectiveMode() instanceof SignMode) {
            return $this->refuse(Response::HTTP_CONFLICT, 'signing_disabled');
        }

        $origin = EmbedOrigin::fromRequest($request);
        $configuredOrigins = config('videocore.origins');

        if ($origin === null || ! is_array($configuredOrigins) || ! EmbedOrigin::isAllowed($origin, $configuredOrigins)) {
            Log::warning('VideoCore: refused to sign an embed because the request origin is not one of videocore.origins. Check VIDEOCORE_ORIGINS and the trusted proxies, then run php artisan videocore:doctor.', [
                'request_origin' => $origin ?? '(not a usable https origin)',
            ]);

            return $this->refuse(Response::HTTP_FORBIDDEN, 'origin_not_allowed');
        }

        $bindAddress = filter_var(config('videocore.sign.bind_ip', false), FILTER_VALIDATE_BOOL);
        $visitorAddress = $bindAddress ? $request->ip() : null;

        if ($bindAddress && $visitorAddress === null) {
            return $this->refuse(Response::HTTP_SERVICE_UNAVAILABLE, 'unavailable');
        }

        if ($signing->effectiveMode() === SignMode::Server) {
            $shopRetryAfter = ServerSignThrottle::hit();

            if ($shopRetryAfter !== null) {
                return $this->refuse(Response::HTTP_TOO_MANY_REQUESTS, 'throttled')->header('Retry-After', (string) $shopRetryAfter);
            }
        }

        try {
            $signed = $signing->sign($embedUrl->videoId(), $origin, $visitorAddress);
        } catch (InvalidEmbedInputException) {
            Log::warning('VideoCore: an embed could not be signed (the signer refused its input).');

            return $this->refuse(Response::HTTP_SERVICE_UNAVAILABLE, 'unavailable');
        } catch (VideoCoreException $exception) {
            return $this->refuseServerSigning($exception);
        }

        return $this->noStore(response()->json([
            'url' => $embedUrl->withSignature($signed->toQuery()),
            'expires' => $signed->expires,
        ]));
    }

    private function refuse(int $status, string $code): JsonResponse
    {
        return $this->noStore(response()->json(['code' => $code], $status));
    }

    /**
     * Maps a failure of server-side signing to the endpoint's usual `{code}` answer plus a translated
     * `message`. Never falls back to local signing, and never puts the exception text, the API key or a
     * signature in the answer or the log: only the HTTP status and the reason code are logged.
     */
    private function refuseServerSigning(VideoCoreException $exception): JsonResponse
    {
        $reason = $exception instanceof VideoCoreApiException ? $exception->reason : null;

        Log::warning('VideoCore: server-side embed signing failed. Run php artisan videocore:doctor.', [
            'reason' => $reason ?? $exception::class,
            'status' => $exception instanceof VideoCoreApiException ? $exception->status : null,
        ]);

        if ($exception instanceof VideoCoreApiException && $exception->isRateLimited()) {
            return $this->refuseWithMessage(Response::HTTP_TOO_MANY_REQUESTS, 'throttled', 'throttled')
                ->header('Retry-After', (string) max(1, $exception->retryAfterSeconds ?? 60));
        }

        return match ($reason) {
            Reason::SigningSecretMissing => $this->refuseWithMessage(Response::HTTP_CONFLICT, 'signing_disabled', 'sign_secret'),
            Reason::OriginNotAllowed => $this->refuseWithMessage(Response::HTTP_FORBIDDEN, 'origin_not_allowed', 'sign_origin'),
            Reason::AbilityMissing => $this->refuseWithMessage(Response::HTTP_SERVICE_UNAVAILABLE, 'signing_key_forbidden', 'sign_key'),
            default => $this->refuseWithMessage(Response::HTTP_SERVICE_UNAVAILABLE, 'unavailable', 'sign_unavailable'),
        };
    }

    private function refuseWithMessage(int $status, string $code, string $messageKey): JsonResponse
    {
        return $this->noStore(response()->json(['code' => $code, 'message' => __('videocore::player.'.$messageKey)], $status));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
