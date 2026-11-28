<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\Uuid;
use Core45\VideoCore\Uploads\UploadCompletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * The page says an upload completed ({@see UploadCompletion}). The answer adds `redirect`: the Blade video
 * page when that admin is loaded, else the Blade connection page, else null (a Filament page navigates
 * itself).
 */
final class UploadCompletedController
{
    public function store(Request $request, UploadCompletion $completion): JsonResponse
    {
        AdminAbilities::authorizeManage();

        $validated = $request->validate([
            'video_id' => ['required', 'string', 'regex:'.Uuid::REGEX],
        ]);

        $outcome = $completion->complete((string) $validated['video_id'], (string) $request->user()?->getAuthIdentifier());

        if ($outcome->isRefused()) {
            return UploadResponses::json($outcome);
        }

        $videoId = (string) $outcome->data['video_id'];

        $redirect = match (true) {
            Route::has('admin.videocore.library.show') => route('admin.videocore.library.show', ['video' => $videoId], absolute: false),
            Route::has('admin.videocore.connection') => route('admin.videocore.connection', absolute: false),
            default => null,
        };

        return UploadResponses::json($outcome, ['redirect' => $redirect]);
    }
}
