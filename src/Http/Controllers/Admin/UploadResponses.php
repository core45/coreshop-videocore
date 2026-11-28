<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Uploads\UploadOutcome;
use Core45\VideoCore\Uploads\UploadRefusal;
use Illuminate\Http\JsonResponse;

/**
 * The JSON answers of the upload endpoints: the outcome's data, or `{reason, message}` with the refusal's
 * status and Retry-After. Always `no-store`.
 */
final class UploadResponses
{
    /**
     * @param  array<string, mixed>  $extra  added to a successful answer
     */
    public static function json(UploadOutcome $outcome, array $extra = []): JsonResponse
    {
        $response = $outcome->refusal instanceof UploadRefusal
            ? self::refusal($outcome->refusal)
            : response()->json([...$outcome->data, ...$extra]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private static function refusal(UploadRefusal $refusal): JsonResponse
    {
        $response = response()->json([
            'reason' => $refusal->reasonKey,
            'message' => __('videocore::uploads.reasons.'.$refusal->reasonKey),
        ], $refusal->status);

        if ($refusal->retryAfterSeconds !== null) {
            $response->headers->set('Retry-After', (string) $refusal->retryAfterSeconds);
        }

        return $response;
    }
}
