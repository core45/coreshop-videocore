<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\EmbedCode;
use Core45\VideoCore\Data\EmbedRule;
use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Videos\ManagesVideoPage;
use Core45\VideoCore\Videos\UsedInReferences;
use Core45\VideoCore\Videos\VideoSnapshot;
use Core45\VideoCore\Videos\VideoWorkspace;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

final class VideoShowController extends Controller
{
    use ManagesVideoPage;

    /** Seconds between two refreshes of the header of a video that is still being processed. */
    private const int POLL_INTERVAL_SECONDS = 5;

    /** The header stops refreshing itself after this many seconds. */
    private const int POLL_LIMIT_SECONDS = 300;

    public function show(string $video, VideoWorkspace $workspace, VideoCoreApi $api, UsedInReferences $usedIn): View|RedirectResponse
    {
        $this->authorizeView();

        $loaded = $workspace->load($video);

        abort_if($loaded->notFound, 404);

        if (! $loaded->snapshot instanceof VideoSnapshot) {
            return redirect()->to($this->libraryUrl())->with('videocore_error', (string) $loaded->notice);
        }

        $snapshot = $loaded->snapshot;
        $shopOrigins = $this->shopOrigins();
        $ruleOrigins = array_map(static fn (EmbedRule $rule): string => $rule->origin, $snapshot->rules);

        return view('videocore::admin.videos.show', [
            'video' => $snapshot,
            'notice' => $loaded->notice,
            'canManage' => $snapshot->isEditable() && ! Gate::denies((string) config('videocore.permissions.manage')),
            'indexUrl' => $this->libraryUrl(),
            'shopOrigins' => $shopOrigins,
            'shopNotAllowed' => $shopOrigins !== [] && array_intersect($shopOrigins, $ruleOrigins) === [],
            'protectionAvailable' => $this->secretIsSet(),
            'embedCode' => $snapshot->isEditable() ? $this->embedCode($api, $video) : null,
            'references' => $usedIn->for($video),
            'posterUrl' => $this->posterUrl($snapshot),
            'poll' => $snapshot->isTransitional() && ! $snapshot->offline
                ? ['url' => route('admin.videocore.videos.status', ['video' => $video]), 'interval' => self::POLL_INTERVAL_SECONDS * 1000, 'limit' => self::POLL_LIMIT_SECONDS * 1000]
                : null,
        ]);
    }

    /**
     * The header as HTML for the light auto-refresh script. `terminal` tells the script to stop.
     */
    public function status(string $video, VideoWorkspace $workspace): JsonResponse
    {
        $this->authorizeView();

        $loaded = $workspace->load($video);

        if ($loaded->notFound) {
            return response()->json(['terminal' => true, 'found' => false], 404);
        }

        if (! $loaded->snapshot instanceof VideoSnapshot || $loaded->snapshot->offline) {
            return response()->json(['terminal' => false, 'error' => true], 503);
        }

        $snapshot = $loaded->snapshot;

        return response()->json([
            'state' => $snapshot->stateCode,
            'terminal' => ! $snapshot->isTransitional(),
            'html' => view('videocore::admin.videos.partials.header', [
                'video' => $snapshot,
                'posterUrl' => $this->posterUrl($snapshot),
            ])->render(),
        ]);
    }

    /**
     * The shop's configured origins, canonical.
     *
     * @return list<string>
     */
    private function shopOrigins(): array
    {
        $origins = [];

        foreach ((array) config('videocore.origins', []) as $origin) {
            $canonical = is_string($origin) ? EmbedOrigin::normalize($origin) : null;

            if ($canonical !== null) {
                $origins[$canonical] = $canonical;
            }
        }

        return array_values($origins);
    }

    private function secretIsSet(): bool
    {
        $secret = config('videocore.embed_secret');

        return is_string($secret) && trim($secret) !== '';
    }

    private function embedCode(VideoCoreApi $api, string $videoId): ?EmbedCode
    {
        try {
            return $api->embedCode($videoId);
        } catch (VideoCoreException) {
            return null;
        }
    }

    /**
     * The admin-only poster route, never a signed URL.
     */
    private function posterUrl(VideoSnapshot $video): ?string
    {
        return $video->hasPoster && ! $video->isDeleted() && Route::has('admin.videocore.library.poster')
            ? route('admin.videocore.library.poster', ['video' => $video->id])
            : null;
    }
}
