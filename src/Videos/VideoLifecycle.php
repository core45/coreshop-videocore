<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The danger zone, shared by every admin driver: reprocess a failed video, archive, delete. Each call checks
 * `videocore_manage` and writes through the API. A retry after a lost answer (`already_archived`,
 * `already_deleted`) counts as success (contract section 14).
 */
final readonly class VideoLifecycle
{
    public function __construct(private VideoWorkspace $workspace) {}

    /**
     * @throws AuthorizationException
     */
    public function reprocess(string $videoId): ActionResult
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return ActionResult::refused((string) __('videocore::videos.errors.video_not_found'));
        }

        try {
            $this->workspace->reprocess($videoId);
        } catch (VideoCoreException $exception) {
            return ActionResult::failed($exception);
        }

        return ActionResult::succeeded((string) __('videocore::videos.saved.reprocess'));
    }

    /**
     * @throws AuthorizationException
     */
    public function archive(string $videoId): ActionResult
    {
        return $this->change($videoId, 'archive', Reason::AlreadyArchived, (string) __('videocore::videos.saved.archive'));
    }

    /**
     * @throws AuthorizationException
     */
    public function delete(string $videoId): ActionResult
    {
        return $this->change($videoId, 'delete', Reason::AlreadyDeleted, (string) __('videocore::videos.saved.delete'));
    }

    /**
     * @param  'archive'|'delete'  $action
     *
     * @throws AuthorizationException
     */
    private function change(string $videoId, string $action, string $alreadyReason, string $message): ActionResult
    {
        AdminAbilities::authorizeManage();

        if (! Uuid::isCanonical($videoId)) {
            return ActionResult::refused((string) __('videocore::videos.errors.video_not_found'));
        }

        try {
            $action === 'archive' ? $this->workspace->archive($videoId) : $this->workspace->delete($videoId);
        } catch (VideoCoreException $exception) {
            if (! $exception instanceof VideoCoreApiException || ! $exception->is($alreadyReason)) {
                return ActionResult::failed($exception);
            }

            $this->workspace->refresh($videoId);
        }

        return ActionResult::succeeded($message);
    }
}
