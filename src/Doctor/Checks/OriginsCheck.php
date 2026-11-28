<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;

/**
 * The shop's configured origins must be canonical embed-rule origins (contract section 5): lowercase
 * https://host, a port only when it is not 443, no path, no query, no fragment, no user info.
 */
#[CheckOrder(70)]
final class OriginsCheck implements Check
{
    public function label(): string
    {
        return 'Shop origins';
    }

    public function run(DoctorContext $context): CheckResult
    {
        $origins = $context->config('origins');

        if (! is_array($origins) || $origins === []) {
            return CheckResult::fail('no origin configured (set VIDEOCORE_ORIGINS or a valid APP_URL)');
        }

        $problems = [];

        foreach ($origins as $origin) {
            $problem = is_string($origin) ? $this->problemWith($origin) : 'is not a string';

            if ($problem !== null) {
                $problems[] = (is_string($origin) ? $origin : '(value)').' '.$problem;
            }
        }

        return $problems === []
            ? CheckResult::ok(implode(', ', array_map(strval(...), $origins)))
            : CheckResult::fail(implode('; ', $problems));
    }

    private function problemWith(string $origin): ?string
    {
        $parts = parse_url($origin);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return 'is not an absolute URL';
        }

        if (strtolower($parts['scheme']) !== 'https') {
            return 'is not https';
        }

        if (isset($parts['path']) && $parts['path'] !== '' || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return 'must be only scheme, host and optional port (no path, query, fragment or user info)';
        }

        if (($parts['port'] ?? null) === 443) {
            return 'must not spell the default port 443';
        }

        if ($origin !== strtolower($origin)) {
            return 'must be lowercase';
        }

        return null;
    }
}
