<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\Uuid;
use Core45\VideoCore\Uploads\UploadTickets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Creates an upload ticket for the admin's modal ({@see UploadTickets}). The response carries the widget
 * URL, which holds the one-time redemption code in its fragment: it is a short-lived secret, so it is
 * answered with `Cache-Control: no-store`, never logged and never rendered into HTML by the server.
 */
final class UploadTicketController
{
    public function store(Request $request, UploadTickets $tickets): JsonResponse
    {
        AdminAbilities::authorizeManage();

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'resume_video_id' => ['nullable', 'string', 'regex:'.Uuid::REGEX],
        ]);

        // The origin comes from the request the browser made, never from input: a page cannot name
        // another origin to be framed by or to receive the widget's messages.
        $outcome = $tickets->create(
            EmbedOrigin::fromRequest($request),
            $request->isSecure(),
            (string) $request->user()?->getAuthIdentifier(),
            isset($validated['title']) ? (string) $validated['title'] : null,
            isset($validated['resume_video_id']) ? (string) $validated['resume_video_id'] : null,
        );

        return UploadResponses::json($outcome);
    }
}
