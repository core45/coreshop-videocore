<?php

declare(strict_types=1);

namespace Core45\VideoCore\Contracts;

use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Analytics\Dimension;
use Core45\VideoCore\Data\Analytics\AnalyticsOverview;
use Core45\VideoCore\Data\Analytics\BandwidthReport;
use Core45\VideoCore\Data\Analytics\DatesReport;
use Core45\VideoCore\Data\Analytics\DimensionReport;
use Core45\VideoCore\Data\Analytics\EngagementReport;
use Core45\VideoCore\Data\Analytics\RetentionReport;
use Core45\VideoCore\Data\Analytics\VideosReport;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;

/**
 * The analytics half of VideoCore API v1 (contract section 10), ability `analytics:read`.
 *
 * Every method throws only VideoCoreException subclasses. A body that does not match the contract
 * becomes a VideoCoreApiException with reason `unrecognised_response`.
 */
interface VideoCoreAnalyticsApi
{
    /**
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function overview(AnalyticsQuery $query): AnalyticsOverview;

    /**
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function videos(AnalyticsQuery $query): VideosReport;

    /**
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function engagement(AnalyticsQuery $query): EngagementReport;

    /**
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function retention(AnalyticsQuery $query): RetentionReport;

    /**
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function dimension(Dimension $dimension, AnalyticsQuery $query): DimensionReport;

    /**
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function dates(AnalyticsQuery $query): DatesReport;

    /**
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function bandwidth(AnalyticsQuery $query): BandwidthReport;
}
