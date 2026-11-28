<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The tabular analytics reports: videos, engagement, retention, by date and bandwidth.
 */
final class AnalyticsReportController extends AnalyticsPageController
{
    public function videos(Request $request): View
    {
        return $this->page($request, 'videocore::admin.analytics.videos', 'admin.videocore.analytics.videos', 'videos',
            static fn (VideoCoreAnalyticsApi $api, AnalyticsQuery $query): array => ['report' => $api->videos($query)],
            ['video' => 'single', 'paged' => true]);
    }

    public function engagement(Request $request): View
    {
        return $this->page($request, 'videocore::admin.analytics.engagement', 'admin.videocore.analytics.engagement', 'engagement',
            static fn (VideoCoreAnalyticsApi $api, AnalyticsQuery $query): array => ['report' => $api->engagement($query)],
            ['video' => 'single', 'paged' => true]);
    }

    public function retention(Request $request): View
    {
        return $this->page($request, 'videocore::admin.analytics.retention', 'admin.videocore.analytics.retention', 'retention',
            static fn (VideoCoreAnalyticsApi $api, AnalyticsQuery $query): array => ['report' => $api->retention($query)],
            ['video' => 'multi'],
            ['maxVideos' => AnalyticsQuery::MAX_RETENTION_VIDEOS]);
    }

    public function dates(Request $request): View
    {
        return $this->page($request, 'videocore::admin.analytics.dates', 'admin.videocore.analytics.dates', 'dates',
            static fn (VideoCoreAnalyticsApi $api, AnalyticsQuery $query): array => ['report' => $api->dates($query)],
            ['video' => 'single', 'by' => ['day', 'week', 'month']]);
    }

    public function bandwidth(Request $request): View
    {
        return $this->page($request, 'videocore::admin.analytics.bandwidth', 'admin.videocore.analytics.bandwidth', 'bandwidth',
            static fn (VideoCoreAnalyticsApi $api, AnalyticsQuery $query): array => ['report' => $api->bandwidth($query)],
            ['video' => 'none', 'by' => ['day', 'month']]);
    }
}
