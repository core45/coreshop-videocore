<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Picker\PickerSearch;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * JSON for the picker modal: a page of the account's videos from the local mirror, or one video by id.
 * It never calls the VideoCore API.
 */
final class PickerSearchController extends Controller
{
    public function search(Request $request, PickerSearch $search): JsonResponse
    {
        abort_if(Gate::denies((string) config('videocore.permissions.access')), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $context = AttachmentContext::fromName($request->string('context')->toString());
        $videoId = $request->string('video')->toString();

        if ($videoId !== '') {
            $row = Uuid::isCanonical($videoId) ? $search->find($context, $videoId) : null;

            return response()->json(['data' => $row === null ? [] : [$row], 'page' => 1, 'last_page' => 1, 'total' => $row === null ? 0 : 1]);
        }

        return response()->json($search->search(
            $context,
            $request->string('q')->toString(),
            $request->string('state')->toString(),
            $request->integer('page', 1),
        ));
    }
}
