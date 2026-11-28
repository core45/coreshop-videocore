<?php

declare(strict_types=1);

namespace Core45\VideoCore\Analytics;

/**
 * The seven analytics endpoints of contract section 10.
 */
enum AnalyticsEndpoint: string
{
    case Overview = 'overview';
    case Videos = 'videos';
    case Engagement = 'engagement';
    case Retention = 'retention';
    case Dimension = 'dimension';
    case Dates = 'dates';
    case Bandwidth = 'bandwidth';

    public function isPaged(): bool
    {
        return in_array($this, [self::Videos, self::Engagement, self::Dimension], true);
    }
}
