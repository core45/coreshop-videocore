<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\PosterPlaceholder;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Support\StrictHttpsUrl;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use League\Uri\Uri;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers a poster request with a 302 to a fresh presigned URL, or with an inline placeholder image.
 * The URL is never stored, cached or logged; the redirect itself is `no-store`.
 */
final class PosterController extends Controller
{
    public function show(string $video, VideoCoreApi $api): HttpResponse
    {
        abort_if(Gate::denies((string) config('videocore.permissions.access')), Response::HTTP_FORBIDDEN, '403 Forbidden');
        abort_unless(Uuid::isCanonical($video), Response::HTTP_NOT_FOUND);

        $accountId = CurrentAccount::fromApi($api);

        if ($accountId === null) {
            return PosterPlaceholder::response();
        }

        $row = VideoCoreVideo::query()->forAccount($accountId)->where('video_id', $video)->first();

        abort_if($row === null, Response::HTTP_NOT_FOUND);

        if (! $row->has_poster || $row->isTombstone() || $this->overSessionLimit()) {
            return PosterPlaceholder::response();
        }

        try {
            $poster = $api->posterUrl($video);
        } catch (VideoCoreException) {
            return PosterPlaceholder::response();
        }

        if (! $this->isAllowedPosterUrl($poster->url)) {
            return PosterPlaceholder::response();
        }

        return new HttpResponse('', Response::HTTP_FOUND, [
            'Location' => $poster->url,
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Only an `https://` URL parsed strictly ({@see StrictHttpsUrl}: no backslash, whitespace, control
     * character or userinfo) whose host is a plain DNS name; when `videocore.library.poster_hosts` is not
     * empty the parsed host must also be listed there (exact, case-insensitive, or a `.suffix` entry).
     */
    private function isAllowedPosterUrl(string $url): bool
    {
        $uri = StrictHttpsUrl::parse($url);
        $host = $uri instanceof Uri ? StrictHttpsUrl::dnsHost($uri) : null;

        if ($host === null) {
            return false;
        }

        $allowed = array_values(array_filter(array_map(
            static fn (mixed $entry): string => strtolower(trim((string) $entry)),
            (array) config('videocore.library.poster_hosts', []),
        )));

        if ($allowed === []) {
            return true;
        }

        return array_any($allowed, fn (string $entry): bool => $host === $entry || (str_starts_with($entry, '.') && str_ends_with($host, $entry)));
    }

    /**
     * One table page shows at most 100 thumbnails and each is one API call, while the key allows 300
     * requests a minute in all. An admin user may fetch 120 posters a minute (`videocore.library.poster_per_minute`);
     * past that the user gets the placeholder instead of an error. Keyed by user, not by session, so opening
     * more tabs does not widen the budget.
     */
    private function overSessionLimit(): bool
    {
        $key = 'videocore-poster:'.auth()->id();
        $max = max(1, (int) config('videocore.library.poster_per_minute', 120));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            return true;
        }

        RateLimiter::hit($key, 60);

        return false;
    }
}
