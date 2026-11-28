<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

enum SyncFailure: string
{
    case NotConfigured = 'not_configured';
    case KeyRefused = 'key_refused';
    case AccountSuspended = 'account_suspended';
    case Unreachable = 'unreachable';
    case RateLimited = 'rate_limited';
    case AbilityMissing = 'ability_missing';
    case ApiError = 'api_error';
    case Paging = 'paging';
    case StateMissing = 'state_missing';
    case TimeBudget = 'time_budget';
}
