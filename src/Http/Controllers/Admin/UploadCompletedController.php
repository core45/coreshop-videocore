<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Support\Uuid;
use Core45\VideoCore\Uploads\UploadCompletedThrottle;
use Core45\VideoCore\Uploads\UploadRefusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page says an upload completed. The only thing taken from the page is the video id; the video is
 * read from the API under the shop's own key (a video of another account is that API's 404) and only
 * then written to the local mirror.
 */
final class UploadCompletedController extends Controller
{
    public function store(Request $request, VideoCoreApi $api): JsonResponse
    {
        abort_if(Gate::denies((string) config('videocore.permissions.manage')), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $validated = $request->validate([
            'video_id' => ['required', 'string', 'regex:'.Uuid::REGEX],
        ]);
        $videoId = (string) $validated['video_id'];

        $wait = UploadCompletedThrottle::hit((string) $request->user()?->getAuthIdentifier());

        if ($wait !== null) {
            return response()->json([
                'reason' => 'local_throttle',
                'message' => __('videocore::uploads.reasons.local_throttle'),
            ], Response::HTTP_TOO_MANY_REQUESTS, ['Retry-After' => (string) $wait]);
        }

        try {
            $video = $api->getVideo($videoId);
            $accountId = $api->account()->accountId;
        } catch (VideoCoreException $exception) {
            $refusal = UploadRefusal::fromException($exception);

            return response()->json([
                'reason' => $refusal->reasonKey,
                'message' => __('videocore::uploads.reasons.'.$refusal->reasonKey),
            ], $refusal->status);
        }

        VideoMirror::forAccount($accountId)->applyItem($video);

        $redirect = Route::has('admin.videocore.library.show')
            ? route('admin.videocore.library.show', ['video' => $video->id], absolute: false)
            : route('admin.videocore.connection', absolute: false);

        return response()->json(['video_id' => $video->id, 'redirect' => $redirect]);
    }
}
