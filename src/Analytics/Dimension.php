<?php

declare(strict_types=1);

namespace Core45\VideoCore\Analytics;

/**
 * The `{dimension}` of GET /analytics/dimensions/{dimension}.
 */
enum Dimension: string
{
    case Country = 'country';
    case Device = 'device';
    case Source = 'source';
}
