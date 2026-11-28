<?php

declare(strict_types=1);

namespace Core45\VideoCore\Uploads;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page says an upload completed, shared by every admin driver. Checks `videocore_manage`. The only
 * thing taken from the page is the video id, refused as "not found" before any API call unless it is a
 * canonical UUID; the video is read from the API under the shop's own key (a
 * video of another account is that API's 404) and only then written to the local mirror. Where to send the
 * admin next is the caller's business.
 */
final readonly class UploadCompletion
{
    public function __construct(private VideoCoreApi $api) {}

    /**
     * @return UploadOutcome data: `video_id`
     *
     * @throws AuthorizationException
     */
    public function complete(string $videoId, string $userKey): UploadOutcome
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return UploadOutcome::refused(new UploadRefusal(Reason::VideoNotFound, Response::HTTP_NOT_FOUND));
        }

        $wait = UploadCompletedThrottle::hit($userKey);

        if ($wait !== null) {
            return UploadOutcome::refused(new UploadRefusal('local_throttle', Response::HTTP_TOO_MANY_REQUESTS, $wait));
        }

        try {
            $video = $this->api->getVideo($videoId);
            $accountId = $this->api->account()->accountId;
        } catch (VideoCoreException $exception) {
            return UploadOutcome::refused(UploadRefusal::fromException($exception));
        }

        VideoMirror::forAccount($accountId)->applyItem($video);

        return UploadOutcome::ok(['video_id' => $video->id]);
    }
}
