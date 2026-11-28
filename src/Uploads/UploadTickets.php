<?php

declare(strict_types=1);

namespace Core45\VideoCore\Uploads;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates an upload ticket for the hosted upload widget, shared by every admin driver. Checks
 * `videocore_manage`. The parent origin must come from the request the browser made, never from input. The
 * answer carries the widget URL, which holds the one-time redemption code: callers must answer it
 * `no-store` and never log or render it server-side.
 */
final readonly class UploadTickets
{
    public function __construct(private VideoCoreApi $api) {}

    /**
     * @param  string|null  $parentOrigin  the origin of the admin page (null: the request had no usable https origin)
     * @param  string  $userKey  throttle key of the admin user
     * @param  string|null  $resumeVideoId  the video of an interrupted upload; refused before any API call unless it is a canonical UUID
     *
     * @throws AuthorizationException
     */
    public function create(?string $parentOrigin, bool $isSecureRequest, string $userKey, ?string $title, ?string $resumeVideoId): UploadOutcome
    {
        AdminAbilities::authorizeManage();

        if ($resumeVideoId !== null && ! Uuid::isCanonical($resumeVideoId)) {
            return UploadOutcome::refused(new UploadRefusal(Reason::ValidationFailed, Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        if ($parentOrigin === null) {
            return UploadOutcome::refused(new UploadRefusal($isSecureRequest ? 'no_origin' : 'not_https', Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $wait = UploadTicketThrottle::hit($userKey);

        if ($wait !== null) {
            return UploadOutcome::refused(new UploadRefusal('local_throttle', Response::HTTP_TOO_MANY_REQUESTS, $wait));
        }

        $title = trim((string) $title);

        try {
            $ticket = $this->api->createUploadTicket(
                parentOrigin: $parentOrigin,
                title: $title === '' ? null : $title,
                origins: array_values(array_filter((array) config('videocore.origins', []), is_string(...))),
                resumeVideoId: $resumeVideoId,
            );
        } catch (VideoCoreException $exception) {
            return UploadOutcome::refused(UploadRefusal::fromException($exception));
        }

        $videoCoreOrigin = UploadWidgetOrigin::configured();

        if ($videoCoreOrigin === null || ! UploadWidgetOrigin::isWidgetUrlOnConfiguredOrigin($ticket->widgetUrl)) {
            return UploadOutcome::refused(new UploadRefusal('unexpected_widget', Response::HTTP_BAD_GATEWAY));
        }

        return UploadOutcome::ok([
            'ticket_id' => $ticket->ticketId,
            'widget_url' => $ticket->widgetUrl,
            'videocore_origin' => $videoCoreOrigin,
            'expires_at' => $ticket->expiresAt->toIso8601String(),
            'resume_video_id' => $ticket->resumeVideoId,
        ]);
    }
}
