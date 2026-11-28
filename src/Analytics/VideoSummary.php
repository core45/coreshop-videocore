<?php

declare(strict_types=1);

namespace Core45\VideoCore\Analytics;

use Core45\VideoCore\Data\Analytics\AnalyticsOverview;
use Core45\VideoCore\Data\Analytics\DimensionReport;
use Core45\VideoCore\Data\Analytics\RetentionCurve;

/**
 * What the per-video analytics summary shows. Either `overview` is set, or `failure` says why not.
 * The side reports (retention curve, top regions, devices, sources) are null when they could not be read.
 */
final readonly class VideoSummary
{
    public function __construct(
        public string $videoId,
        public ?AnalyticsOverview $overview = null,
        public ?RetentionCurve $retention = null,
        public ?DimensionReport $countries = null,
        public ?DimensionReport $devices = null,
        public ?DimensionReport $sources = null,
        public ?AnalyticsFailure $failure = null,
    ) {}

    public function isAvailable(): bool
    {
        return $this->overview instanceof AnalyticsOverview;
    }
}
