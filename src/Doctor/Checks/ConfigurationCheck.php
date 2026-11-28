<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;

#[CheckOrder(10)]
final class ConfigurationCheck implements Check
{
    public function label(): string
    {
        return 'Configuration';
    }

    public function run(DoctorContext $context): CheckResult
    {
        $missing = [];

        foreach (['url' => 'VIDEOCORE_URL', 'api_key' => 'VIDEOCORE_API_KEY'] as $key => $env) {
            $value = $context->config($key);

            if (! is_string($value) || trim($value) === '') {
                $missing[] = $env;
            }
        }

        return $missing === []
            ? CheckResult::ok('URL and API key are set')
            : CheckResult::fail('missing '.implode(' and ', $missing));
    }
}
