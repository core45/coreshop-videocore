<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Videos\ActionStatus;
use Core45\VideoCore\Videos\ManagesVideoPage;
use Core45\VideoCore\Videos\VideoLifecycle;
use Illuminate\Http\RedirectResponse;

/**
 * The danger zone of the Blade video page, thin wrappers around {@see VideoLifecycle}.
 */
final class VideoActionsController
{
    use ManagesVideoPage;

    public function reprocess(string $video, VideoLifecycle $lifecycle): RedirectResponse
    {
        $this->authorizeManage();

        return $this->respond($lifecycle->reprocess($video), $video, 'status', 'danger', 'danger');
    }

    public function archive(string $video, VideoLifecycle $lifecycle): RedirectResponse
    {
        $this->authorizeManage();

        return $this->respond($lifecycle->archive($video), $video, 'status', 'danger', 'danger');
    }

    public function destroy(string $video, VideoLifecycle $lifecycle): RedirectResponse
    {
        $this->authorizeManage();

        $result = $lifecycle->delete($video);

        if ($result->status !== ActionStatus::Succeeded) {
            return $this->respond($result, $video, 'danger', 'danger');
        }

        return redirect()->to($this->libraryUrl())->with('videocore_status', (string) $result->message);
    }
}
