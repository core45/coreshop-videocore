<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Sync\RunSyncJob;
use Core45\VideoCore\Sync\SyncMode;
use Core45\VideoCore\Sync\SyncOutcome;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class SyncController extends Controller
{
    /**
     * "Sync now": an incremental sync on the queue when the host has a real queue, otherwise right
     * here with a short time budget (`videocore.sync.web_budget_seconds`); the rest resumes next time.
     */
    public function run(VideoSynchronizer $synchronizer): RedirectResponse
    {
        abort_if(Gate::denies((string) config('videocore.permissions.manage')), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $back = redirect()->to(url()->previous(route('admin.videocore.connection')));

        if ($this->hasRealQueue()) {
            dispatch(new RunSyncJob);

            return $back->with('videocore_notice', __('videocore::sync.flash.queued'));
        }

        $result = $synchronizer->run(SyncMode::Incremental, max(1, (int) config('videocore.sync.web_budget_seconds', 20)));

        return match ($result->outcome) {
            SyncOutcome::Completed => $back->with('videocore_status', __('videocore::sync.flash.completed')),
            SyncOutcome::Skipped => $back->with('videocore_notice', __('videocore::sync.flash.skipped')),
            SyncOutcome::Partial => $back->with('videocore_notice', __('videocore::sync.flash.partial')),
            SyncOutcome::Failed => $back->with('videocore_error', __('videocore::sync.failure.'.$result->failureKey())),
        };
    }

    private function hasRealQueue(): bool
    {
        return ! in_array(config('queue.default'), ['sync', 'null', null], true);
    }
}
