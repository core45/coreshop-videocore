<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Attachment\AttachmentContext;
use Core45\VideoCore\Picker\PickerSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON for the picker modal ({@see PickerSearch::respond()}): a page of the account's videos from the local
 * mirror, or one video by id. It never calls the VideoCore API.
 */
final class PickerSearchController
{
    public function search(Request $request, PickerSearch $search): JsonResponse
    {
        return response()->json($search->respond(
            AttachmentContext::fromName($request->string('context')->toString()),
            $request->string('video')->toString(),
            $request->string('q')->toString(),
            $request->string('state')->toString(),
            $request->integer('page', 1),
        ));
    }
}
