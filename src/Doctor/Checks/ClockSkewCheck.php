<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Throwable;

/**
 * Signed embeds expire after 300 seconds (contract section 14), so a shop clock that is off breaks
 * them. Compares this server's clock with the `Date` header of the probe answer.
 */
#[CheckOrder(60)]
final class ClockSkewCheck implements Check
{
    public const int WARN_SECONDS = 30;

    public const int FAIL_SECONDS = 120;

    public function label(): string
    {
        return 'Clock difference';
    }

    public function run(DoctorContext $context): CheckResult
    {
        $probe = $context->probe();

        if (! $probe->reachedServer()) {
            return CheckResult::skip('server not reachable');
        }

        $header = $probe->serverDate();

        if ($header === null) {
            return CheckResult::warn('the answer has no Date header, so the clock cannot be compared');
        }

        try {
            $serverTime = CarbonImmutable::parse($header);
        } catch (Throwable) {
            return CheckResult::warn('the Date header is not a valid date');
        }

        $skew = abs(CarbonImmutable::now()->getTimestamp() - $serverTime->getTimestamp());
        $detail = $skew.' seconds between this server and VideoCore (signed embeds live 300 seconds)';

        return match (true) {
            $skew > self::FAIL_SECONDS => CheckResult::fail($detail),
            $skew > self::WARN_SECONDS => CheckResult::warn($detail),
            default => CheckResult::ok($detail),
        };
    }
}
