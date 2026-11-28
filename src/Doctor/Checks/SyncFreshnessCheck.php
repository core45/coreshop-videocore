<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Sync\SyncSettings;
use Core45\VideoCore\Sync\SyncStateStore;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * The video mirror must be kept fresh by the scheduler: WARN when the last successful sync is older
 * than three intervals, FAIL when it is older than a day or there never was one. The last error text
 * is stored by the synchroniser and never contains a secret.
 */
#[CheckOrder(90)]
final readonly class SyncFreshnessCheck implements Check
{
    public function __construct(private SyncStateStore $state) {}

    public function label(): string
    {
        return 'Video sync';
    }

    public function run(DoctorContext $context): CheckResult
    {
        if (! SyncSettings::isConfigured()) {
            return CheckResult::skip('VideoCore is not configured');
        }

        if (! $this->state->available()) {
            return CheckResult::fail('the sync state table is missing, run the package migrations');
        }

        $snapshot = $this->state->snapshot();
        $error = $snapshot->lastError === null ? '' : '; last error: '.OutputFormatter::escape($snapshot->lastError);

        if (! $snapshot->lastSuccessAt instanceof CarbonImmutable) {
            return CheckResult::fail('no successful sync yet, run php artisan videocore:sync'.$error);
        }

        $age = max(0, CarbonImmutable::now()->getTimestamp() - $snapshot->lastSuccessAt->getTimestamp());
        $minutes = intdiv($age, 60);
        $detail = 'last successful sync '.$minutes.' minutes ago'.$error;

        return match (true) {
            $age > 86400 => CheckResult::fail($detail),
            $age > 3 * SyncSettings::intervalMinutes() * 60 => CheckResult::warn($detail),
            default => CheckResult::ok($detail),
        };
    }
}
