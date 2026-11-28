<?php

declare(strict_types=1);

namespace Core45\VideoCore\Library;

use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Support\AdminAbilities;
use Core45\VideoCore\Support\StrictHttpsUrl;
use Core45\VideoCore\Support\Uuid;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\RateLimiter;
use League\Uri\Uri;

/**
 * Finds a fresh presigned poster URL for a video of the current account, shared by every admin driver.
 * Checks `videocore_access`. The URL is never stored, cached or logged.
 */
final readonly class PosterRedirect
{
    public const string NOT_FOUND = 'not_found';

    public const string PLACEHOLDER = 'placeholder';

    public function __construct(private VideoCoreApi $api) {}

    /**
     * The poster URL, or {@see self::NOT_FOUND} (no such video in this account's mirror, answer 404) or
     * {@see self::PLACEHOLDER} (show the placeholder image).
     *
     * @throws AuthorizationException
     */
    public function resolve(string $videoId, int|string|null $userKey): string
    {
        AdminAbilities::authorizeAccess();

        if (! Uuid::isCanonical($videoId)) {
            return self::NOT_FOUND;
        }

        $accountId = CurrentAccount::fromApi($this->api);

        if ($accountId === null) {
            return self::PLACEHOLDER;
        }

        $row = VideoCoreVideo::query()->forAccount($accountId)->where('video_id', $videoId)->first();

        if ($row === null) {
            return self::NOT_FOUND;
        }

        if (! $row->has_poster || $row->isTombstone() || $this->overUserLimit($userKey)) {
            return self::PLACEHOLDER;
        }

        try {
            $poster = $this->api->posterUrl($videoId);
        } catch (VideoCoreException) {
            return self::PLACEHOLDER;
        }

        return $this->isAllowedPosterUrl($poster->url) ? $poster->url : self::PLACEHOLDER;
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
    private function overUserLimit(int|string|null $userKey): bool
    {
        $key = 'videocore-poster:'.$userKey;
        $max = max(1, (int) config('videocore.library.poster_per_minute', 120));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            return true;
        }

        RateLimiter::hit($key, 60);

        return false;
    }
}
