<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The ranked dimension reports: regions (country), devices and sources.
 */
final class AnalyticsDimensionController extends AnalyticsPageController
{
    public function regions(Request $request): View
    {
        return $this->dimension($request, Dimension::Country, 'regions');
    }

    public function devices(Request $request): View
    {
        return $this->dimension($request, Dimension::Device, 'devices');
    }

    public function sources(Request $request): View
    {
        return $this->dimension($request, Dimension::Source, 'sources');
    }

    private function dimension(Request $request, Dimension $dimension, string $section): View
    {
        return $this->page($request, 'videocore::admin.analytics.dimension', 'admin.videocore.analytics.'.$section, $section,
            static fn (VideoCoreAnalyticsApi $api, AnalyticsQuery $query): array => ['report' => $api->dimension($dimension, $query)],
            ['video' => 'single', 'paged' => true],
            ['dimension' => $dimension]);
    }
}
