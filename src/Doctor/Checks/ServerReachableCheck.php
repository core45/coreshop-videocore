<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Api\ApiResponse;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[CheckOrder(30)]
final class ServerReachableCheck implements Check
{
    public function label(): string
    {
        return 'Server reachable';
    }

    public function run(DoctorContext $context): CheckResult
    {
        if (! $context->isConfigured()) {
            return CheckResult::skip('not configured');
        }

        $probe = $context->probe();

        if ($probe->unavailable instanceof VideoCoreUnavailable) {
            return CheckResult::fail(OutputFormatter::escape($probe->unavailable->getMessage()));
        }

        if ($probe->response instanceof ApiResponse) {
            return CheckResult::ok('answered HTTP '.$probe->response->status);
        }

        return $probe->apiError instanceof VideoCoreApiException
            ? CheckResult::ok('answered HTTP '.$probe->apiError->status)
            : CheckResult::fail('no answer');
    }
}
