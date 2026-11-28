<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Support\ConnectionLinks;
use Core45\VideoCore\Support\ConnectionStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class ConnectionController
{
    public function show(VideoCoreApi $api): View
    {
        abort_if(Gate::denies((string) config('videocore.permissions.access')), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $status = ConnectionStatus::check($api);

        return view('videocore::admin.connection', [
            'checks' => ConnectionLinks::settings(),
            'status' => $status,
            'panelUrl' => ConnectionLinks::panelUrl(),
            'actionUrl' => ConnectionLinks::sameSiteUrl($status->actionUrl),
        ]);
    }

    /**
     * "Check again": forgets the cached account answer, then shows the page, which asks the server.
     */
    public function check(VideoCoreApi $api): RedirectResponse
    {
        abort_if(Gate::denies((string) config('videocore.permissions.manage')), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $api->forgetCache();

        return to_route('admin.videocore.connection');
    }
}
