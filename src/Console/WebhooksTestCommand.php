<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console;

use Core45\VideoCore\Console\Webhooks\ReceiverAddress;
use Core45\VideoCore\Console\Webhooks\WebhookCommandRefused;
use Core45\VideoCore\Console\Webhooks\WebhookMessages;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\WebhookDelivery;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Webhooks\ReceivedWebhookEvent;
use Core45\VideoCore\Webhooks\WebhookEventStore;
use Core45\VideoCore\Webhooks\WebhookOutcome;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * `videocore:webhooks:test`: asks VideoCore to send a `webhook.test` event to this shop's endpoint, then waits
 * up to 20 seconds for the receiver's event table to show that exact event as accepted. On a timeout it reads
 * the delivery log and says what VideoCore saw. A 429 from VideoCore says when to try again.
 *
 * Exit code 0 the receiver accepted the event; 1 anything else.
 */
#[Description('Send a test event from VideoCore to this shop and wait for the receiver to accept it')]
#[Signature('videocore:webhooks:test')]
final class WebhooksTestCommand extends Command
{
    private const int WAIT_SECONDS = 20;

    public function handle(VideoCoreApi $api): int
    {
        try {
            $url = ReceiverAddress::url();
        } catch (WebhookCommandRefused $refused) {
            return $this->refuse($refused->getMessage());
        }

        if (! Schema::hasTable(WebhookEventStore::TABLE)) {
            return $this->refuse('The webhook events table is missing. Run the package migrations first.');
        }

        try {
            $endpoint = $this->endpointWithUrl($api->listWebhookEndpoints(), $url);

            if (! $endpoint instanceof WebhookEndpoint) {
                return $this->refuse('This shop is not registered at VideoCore (no endpoint has '.$url.'). Run: php artisan videocore:webhooks:register');
            }

            if (! $endpoint->active) {
                return $this->refuse('The endpoint is disabled in VideoCore ('.WebhookMessages::disabledReason($endpoint->disabledReason).'), so it cannot be tested. Reactivate it in VideoCore first.');
            }

            CurrentAccount::fromApi($api);

            $event = $api->sendWebhookTest($endpoint->id);
        } catch (VideoCoreException $exception) {
            return $this->refuse(WebhookMessages::failure($exception));
        }

        if (! WebhookSettings::active()) {
            $this->warn('The receiver here is switched off (VIDEOCORE_WEBHOOKS_ENABLED or VIDEOCORE_WEBHOOK_SECRET is not set), so the test will fail until it is on.');
        }

        $this->line('Test event '.OutputFormatter::escape($event->eventId).' queued. Waiting up to '.self::WAIT_SECONDS.' seconds for the receiver...');

        $accepted = $this->waitForReceiver($event->eventId);

        if ($accepted === true) {
            $this->info('Success: the receiver accepted the test event. Webhooks work end to end.');

            return self::SUCCESS;
        }

        $this->error('The receiver did not accept the test event within '.self::WAIT_SECONDS.' seconds.');
        $this->line(OutputFormatter::escape($accepted === false ? $this->hint($api, $endpoint, $event->eventId) : $accepted));

        return self::FAILURE;
    }

    /**
     * True once the event is stored as a test; a sentence when it arrived but was recorded differently;
     * false when it never arrived.
     */
    private function waitForReceiver(string $eventId): bool|string
    {
        $stillProcessing = false;

        for ($second = 0; $second <= self::WAIT_SECONDS; $second++) {
            $received = ReceivedWebhookEvent::query()->where('event_id', $eventId)->first();

            if ($received instanceof ReceivedWebhookEvent && $received->outcome === WebhookOutcome::Test) {
                return true;
            }

            if ($received instanceof ReceivedWebhookEvent && $received->outcome !== WebhookOutcome::Pending) {
                return 'The event arrived but was recorded as "'.$received->outcome->value.'": the receiver did not treat it as a test of this account. Run php artisan videocore:sync, then try again.';
            }

            $stillProcessing = $received instanceof ReceivedWebhookEvent;

            if ($second < self::WAIT_SECONDS) {
                Sleep::for(1)->second();
            }
        }

        return $stillProcessing ? 'The receiver stored the event but did not finish processing it. Check the shop error log.' : false;
    }

    private function hint(VideoCoreApi $api, WebhookEndpoint $endpoint, string $eventId): string
    {
        try {
            $deliveries = $api->listWebhookDeliveries($endpoint->id, null, 10)->deliveries;
        } catch (VideoCoreException) {
            return 'VideoCore could not tell what happened to the event. Run php artisan videocore:webhooks:status in a minute.';
        }

        $delivery = array_find($deliveries, static fn (WebhookDelivery $row): bool => $row->eventId === $eventId);

        if (! $delivery instanceof WebhookDelivery) {
            return 'VideoCore has no delivery for the event yet. Its queue may be busy: run php artisan videocore:webhooks:status in a minute.';
        }

        if ($delivery->status === 'pending' && $delivery->attempts === 0) {
            return 'VideoCore has not tried to deliver the event yet. Its queue may be busy: run php artisan videocore:webhooks:status in a minute.';
        }

        if ($delivery->status === 'succeeded') {
            return 'VideoCore got a success answer, but the event is not in the receiver table. The receiver may belong to another application or database: check the shop\'s APP_URL and DNS.';
        }

        return WebhookMessages::deliveryProblem($delivery->lastStatusCode, $delivery->lastErrorClass);
    }

    /**
     * @param  list<WebhookEndpoint>  $endpoints
     */
    private function endpointWithUrl(array $endpoints, string $url): ?WebhookEndpoint
    {
        return array_find(
            $endpoints,
            static fn (WebhookEndpoint $endpoint): bool => strtolower(rtrim($endpoint->url, '/')) === strtolower(rtrim($url, '/')),
        );
    }

    private function refuse(string $sentence): int
    {
        $this->error(OutputFormatter::escape($sentence));

        return self::FAILURE;
    }
}
