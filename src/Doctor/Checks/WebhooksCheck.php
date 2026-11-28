<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Carbon\CarbonImmutable;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Webhooks\WebhookEventStore;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Support\Facades\Schema;

/**
 * The webhook receiver, when switched on, needs a secret, an https address and a sign of life: VideoCore
 * disables an endpoint after repeated failures and never replays what it missed. The secret is never printed.
 */
#[CheckOrder(100)]
final readonly class WebhooksCheck implements Check
{
    public function __construct(private WebhookEventStore $events) {}

    public function label(): string
    {
        return 'Webhooks';
    }

    public function run(DoctorContext $context): CheckResult
    {
        if (! WebhookSettings::enabled()) {
            return CheckResult::ok('webhooks are disabled; the shop syncs by schedule only');
        }

        if (! WebhookSettings::active()) {
            return CheckResult::fail('webhooks are enabled but no secret is set (VIDEOCORE_WEBHOOK_SECRET)');
        }

        $url = route('videocore.webhooks.receive');

        if (! str_starts_with(strtolower($url), 'https://') && ! app()->environment(['local', 'testing'])) {
            return CheckResult::fail('the receiver address '.$url.' is not https; VideoCore only delivers to https');
        }

        if (! Schema::hasTable(WebhookEventStore::TABLE)) {
            return CheckResult::fail('the webhook events table is missing, run the package migrations');
        }

        $last = $this->events->lastAcceptedAt();
        $hint = 'VideoCore may have disabled the endpoint after repeated failures: check the Webhooks page in VideoCore and send a test event';

        if (! $last instanceof CarbonImmutable) {
            return CheckResult::warn('no event received yet; '.$hint);
        }

        $shown = $last->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i T');

        return $last->lessThan(CarbonImmutable::now()->subDay())
            ? CheckResult::warn('last event received '.$shown.', more than a day ago; '.$hint)
            : CheckResult::ok('last event received '.$shown);
    }
}
