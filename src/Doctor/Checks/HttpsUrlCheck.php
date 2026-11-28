<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;

#[CheckOrder(20)]
final class HttpsUrlCheck implements Check
{
    public function label(): string
    {
        return 'URL uses https';
    }

    public function run(DoctorContext $context): CheckResult
    {
        $url = $context->config('url');

        if (! is_string($url) || trim($url) === '') {
            return CheckResult::skip('no URL configured');
        }

        $scheme = strtolower((string) parse_url(trim($url), PHP_URL_SCHEME));

        return $scheme === 'https'
            ? CheckResult::ok('the API key is only sent over TLS')
            : CheckResult::fail('the URL does not start with https://; the API is HTTPS only and the key would travel unencrypted');
    }
}
