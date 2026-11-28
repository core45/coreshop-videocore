<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Video;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Mirror\VideoMirror;
use Core45\VideoCore\Models\VideoCoreVideo;

/**
 * Reads and writes one video through the API and keeps the local mirror row in step.
 *
 * Every successful write passes the API's own answer to `VideoMirror::applyItem()`, so the mirror
 * never holds a value the server did not send. Mirror work is best effort: a failure to resolve the
 * account or to refresh never turns a successful API write into an error.
 */
final readonly class VideoWorkspace
{
    /** Canonical (lower-case) video id; used as the route constraint of `{video}`. */
    public function __construct(private VideoCoreApi $api) {}

    /**
     * The video live from the API (refreshing the mirror), or, when the API cannot answer, the saved
     * mirror row with a notice. An unknown id is "not found" (and drops a stale mirror row).
     */
    public function load(string $videoId): LoadedVideo
    {
        try {
            $video = $this->api->getVideo($videoId);
        } catch (VideoCoreApiException $exception) {
            if ($exception->is(Reason::VideoNotFound)) {
                $this->mirrorFor()?->forget($videoId);

                return LoadedVideo::notFound();
            }

            return $this->fallback($videoId, $exception);
        } catch (VideoCoreException $exception) {
            return $this->fallback($videoId, $exception);
        }

        $this->remember($video);

        return LoadedVideo::live(VideoSnapshot::fromVideo($video));
    }

    /**
     * @param  array{title?: string, description?: string|null, embed?: array<string, mixed>}  $fields
     *
     * @throws VideoCoreException
     */
    public function update(string $videoId, array $fields): Video
    {
        return $this->remember($this->api->updateVideo($videoId, $fields));
    }

    /**
     * @throws VideoCoreException
     */
    public function archive(string $videoId): Video
    {
        return $this->remember($this->api->archiveVideo($videoId));
    }

    /**
     * @throws VideoCoreException
     */
    public function delete(string $videoId): Video
    {
        return $this->remember($this->api->deleteVideo($videoId));
    }

    /**
     * @throws VideoCoreException
     */
    public function reprocess(string $videoId): Video
    {
        return $this->remember($this->api->reprocessVideo($videoId));
    }

    /**
     * Re-reads the video and applies it to the mirror, for writes whose own answer is not a video
     * (embed rules) and for retries that count as success. Never throws.
     */
    public function refresh(string $videoId): void
    {
        try {
            $this->remember($this->api->getVideo($videoId));
        } catch (VideoCoreException) {
            // The write already succeeded; the next sync or page view refreshes the mirror.
        }
    }

    private function remember(Video $video): Video
    {
        $this->mirrorFor()?->applyItem($video);

        return $video;
    }

    private function fallback(string $videoId, VideoCoreException $exception): LoadedVideo
    {
        $notice = ApiMessages::forException($exception);
        $row = $this->savedRow($videoId);

        return $row instanceof VideoCoreVideo
            ? LoadedVideo::offline(VideoSnapshot::fromRow($row), $notice)
            : LoadedVideo::unavailable($notice);
    }

    /**
     * The mirror row of the video under the current account only.
     */
    private function savedRow(string $videoId): ?VideoCoreVideo
    {
        return $this->mirrorFor()?->find($videoId);
    }

    /**
     * The mirror of the current account: from the API, else the remembered account. Null when the account
     * is unknown, so another account's rows are never read.
     */
    private function mirrorFor(): ?VideoMirror
    {
        try {
            $accountId = $this->api->account()->accountId;
            CurrentAccount::remember($accountId);
        } catch (VideoCoreException) {
            $accountId = CurrentAccount::lastKnown();
        }

        return $accountId === null ? null : VideoMirror::forAccount($accountId);
    }
}
