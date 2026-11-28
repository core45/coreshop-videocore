<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Support\Uuid;
use Core45\VideoCore\Uploads\UploadRefusal;
use Core45\VideoCore\Uploads\UploadTicketThrottle;
use Core45\VideoCore\Uploads\UploadWidgetOrigin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates an upload ticket for the admin's modal. The response carries the widget URL, which holds the
 * one-time redemption code in its fragment: it is a short-lived secret, so it is answered with
 * `Cache-Control: no-store`, never logged and never rendered into HTML by the server.
 */
final class UploadTicketController extends Controller
{
    public function store(Request $request, VideoCoreApi $api): JsonResponse
    {
        abort_if(Gate::denies((string) config('videocore.permissions.manage')), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'resume_video_id' => ['nullable', 'string', 'regex:'.Uuid::REGEX],
        ]);

        // The origin comes from the request the browser made, never from input: a page cannot name
        // another origin to be framed by or to receive the widget's messages.
        $parentOrigin = EmbedOrigin::fromRequest($request);

        if ($parentOrigin === null) {
            return $this->refusal($request->isSecure() ? 'no_origin' : 'not_https', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $wait = UploadTicketThrottle::hit((string) $request->user()?->getAuthIdentifier());

        if ($wait !== null) {
            return $this->refusal('local_throttle', Response::HTTP_TOO_MANY_REQUESTS, $wait);
        }

        $title = isset($validated['title']) ? trim((string) $validated['title']) : '';
        $resumeVideoId = isset($validated['resume_video_id']) ? (string) $validated['resume_video_id'] : null;

        try {
            $ticket = $api->createUploadTicket(
                parentOrigin: $parentOrigin,
                title: $title === '' ? null : $title,
                origins: array_values(array_filter((array) config('videocore.origins', []), is_string(...))),
                resumeVideoId: $resumeVideoId,
            );
        } catch (VideoCoreException $exception) {
            $refusal = UploadRefusal::fromException($exception);

            return $this->refusal($refusal->reasonKey, $refusal->status, $refusal->retryAfterSeconds);
        }

        $videoCoreOrigin = UploadWidgetOrigin::configured();

        if ($videoCoreOrigin === null || ! UploadWidgetOrigin::isWidgetUrlOnConfiguredOrigin($ticket->widgetUrl)) {
            return $this->refusal('unexpected_widget', Response::HTTP_BAD_GATEWAY);
        }

        return $this->noStore(response()->json([
            'ticket_id' => $ticket->ticketId,
            'widget_url' => $ticket->widgetUrl,
            'videocore_origin' => $videoCoreOrigin,
            'expires_at' => $ticket->expiresAt->toIso8601String(),
            'resume_video_id' => $ticket->resumeVideoId,
        ]));
    }

    private function refusal(string $reasonKey, int $status, ?int $retryAfterSeconds = null): JsonResponse
    {
        $response = response()->json([
            'reason' => $reasonKey,
            'message' => __('videocore::uploads.reasons.'.$reasonKey),
        ], $status);

        if ($retryAfterSeconds !== null) {
            $response->headers->set('Retry-After', (string) $retryAfterSeconds);
        }

        return $this->noStore($response);
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
