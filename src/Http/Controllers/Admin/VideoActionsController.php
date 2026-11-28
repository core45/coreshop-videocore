<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Videos\ManagesVideoPage;
use Core45\VideoCore\Videos\VideoWorkspace;
use Illuminate\Http\RedirectResponse;

/**
 * The danger zone: reprocess a failed video, archive, delete. A retry after a lost answer
 * (`already_archived`, `already_deleted`) counts as success (contract section 14).
 */
final class VideoActionsController extends Controller
{
    use ManagesVideoPage;

    public function reprocess(string $video, VideoWorkspace $workspace): RedirectResponse
    {
        $this->authorizeManage();

        try {
            $workspace->reprocess($video);
        } catch (VideoCoreException $exception) {
            return $this->failed($video, 'danger', $exception);
        }

        return $this->succeeded($video, 'status', __('videocore::videos.saved.reprocess'));
    }

    public function archive(string $video, VideoWorkspace $workspace): RedirectResponse
    {
        $this->authorizeManage();

        try {
            $workspace->archive($video);
        } catch (VideoCoreException $exception) {
            if (! $this->isAlready($exception, Reason::AlreadyArchived)) {
                return $this->failed($video, 'danger', $exception);
            }

            $workspace->refresh($video);
        }

        return $this->succeeded($video, 'status', __('videocore::videos.saved.archive'));
    }

    public function destroy(string $video, VideoWorkspace $workspace): RedirectResponse
    {
        $this->authorizeManage();

        try {
            $workspace->delete($video);
        } catch (VideoCoreException $exception) {
            if (! $this->isAlready($exception, Reason::AlreadyDeleted)) {
                return $this->failed($video, 'danger', $exception);
            }

            $workspace->refresh($video);
        }

        return redirect()->to($this->libraryUrl())->with('videocore_status', __('videocore::videos.saved.delete'));
    }

    private function isAlready(VideoCoreException $exception, string $reason): bool
    {
        return $exception instanceof VideoCoreApiException && $exception->is($reason);
    }
}
