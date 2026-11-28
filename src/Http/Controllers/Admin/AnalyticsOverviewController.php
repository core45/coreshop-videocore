<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Closure;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Data\Analytics\DimensionReport;
use Core45\VideoCore\Data\Analytics\VideosReport;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Support\ConnectionStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Analytics overview: tiles, daily chart, the first rows of the videos and dimension reports, and the
 * account's quota cards. Only the overview call is required; every other block fails quietly to null.
 */
final class AnalyticsOverviewController extends AnalyticsPageController
{
    private const int TOP_ROWS = 5;

    public function index(Request $request, VideoCoreApi $api): View
    {
        $this->authorizeAccess();

        $status = ConnectionStatus::check($api);

        if ($status->account instanceof Account) {
            CurrentAccount::remember($status->account->accountId);
        }

        return $this->page(
            $request,
            'videocore::admin.analytics.index',
            'admin.videocore.analytics.index',
            'index',
            static function (VideoCoreAnalyticsApi $analytics, AnalyticsQuery $query): array {
                $overview = $analytics->overview($query);
                $top = $query->withPage(1)->withPerPage(self::TOP_ROWS);

                return [
                    'overview' => $overview,
                    'topVideos' => $query->videoId === null ? self::optional(static fn (): VideosReport => $analytics->videos($top)) : null,
                    'topCountries' => self::optional(static fn (): DimensionReport => $analytics->dimension(Dimension::Country, $top)),
                    'topDevices' => self::optional(static fn (): DimensionReport => $analytics->dimension(Dimension::Device, $top)),
                    'topSources' => self::optional(static fn (): DimensionReport => $analytics->dimension(Dimension::Source, $top)),
                ];
            },
            extra: ['account' => $status->account],
            accountId: $status->account?->accountId,
        );
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $load
     * @return T|null
     */
    private static function optional(Closure $load): mixed
    {
        try {
            return $load();
        } catch (VideoCoreException) {
            return null;
        }
    }
}
