<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Core45\VideoCore\Console\Webhooks\ReceiverAddress;
use Core45\VideoCore\Console\Webhooks\WebhookCommandRefused;
use Core45\VideoCore\Console\Webhooks\WebhookMessages;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\SubscribableWebhookEvents;
use Core45\VideoCore\Data\WebhookDelivery;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Webhooks\WebhookSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * `videocore:webhooks:status`: lists the webhook endpoints of the account with their state, and the latest
 * deliveries of the endpoint that has this shop's receiver address. "Last success" comes from the first page
 * of each endpoint's delivery log (the endpoint resource itself carries no such field), so an endpoint whose
 * last success is older than that page shows "none recently". Read-only.
 */
#[Description('Show the account\'s webhook endpoints and the latest deliveries to this shop')]
#[Signature('videocore:webhooks:status')]
final class WebhooksStatusCommand extends Command
{
    private const int DELIVERIES_SHOWN = 10;

    public function handle(VideoCoreApi $api): int
    {
        try {
            $endpoints = $api->listWebhookEndpoints();
        } catch (VideoCoreException $exception) {
            $this->error(OutputFormatter::escape(WebhookMessages::failure($exception)));

            return self::FAILURE;
        }

        $this->printReceiver();

        if ($endpoints === []) {
            $this->line('No webhook endpoints are registered for this account. Run: php artisan videocore:webhooks:register');

            return self::SUCCESS;
        }

        $own = $this->ownEndpoint($endpoints);
        $ownDeliveries = [];
        $rows = [];

        foreach ($endpoints as $endpoint) {
            $deliveries = $this->deliveriesOf($api, $endpoint);

            if ($own instanceof WebhookEndpoint && $endpoint->id === $own->id && $deliveries !== null) {
                $ownDeliveries = $deliveries;
            }

            $rows[] = $this->endpointRow($endpoint, $deliveries, $own instanceof WebhookEndpoint && $endpoint->id === $own->id);
        }

        $this->table(['Receiver URL', 'Events', 'State', 'Last success', 'Failures in a row'], $rows);

        if (! $own instanceof WebhookEndpoint) {
            $this->warn('None of these endpoints has this shop\'s receiver address. Run: php artisan videocore:webhooks:register');

            return self::SUCCESS;
        }

        $this->printDeliveries($ownDeliveries);

        return self::SUCCESS;
    }

    private function printReceiver(): void
    {
        $this->line('Receiver here: '.(WebhookSettings::enabled() ? 'enabled' : 'disabled (VIDEOCORE_WEBHOOKS_ENABLED)').', secret '.(WebhookSettings::active() || WebhookSettings::secrets() !== [] ? 'set' : 'not set (VIDEOCORE_WEBHOOK_SECRET)').'.');
    }

    /**
     * @param  list<WebhookEndpoint>  $endpoints
     */
    private function ownEndpoint(array $endpoints): ?WebhookEndpoint
    {
        try {
            $url = strtolower(rtrim(ReceiverAddress::url(), '/'));
        } catch (WebhookCommandRefused) {
            return null;
        }

        foreach ($endpoints as $endpoint) {
            if (strtolower(rtrim($endpoint->url, '/')) === $url) {
                return $endpoint;
            }
        }

        return null;
    }

    /**
     * The newest page of the delivery log, or null when VideoCore could not give it.
     *
     * @return list<WebhookDelivery>|null
     */
    private function deliveriesOf(VideoCoreApi $api, WebhookEndpoint $endpoint): ?array
    {
        try {
            return $api->listWebhookDeliveries($endpoint->id)->deliveries;
        } catch (VideoCoreException) {
            return null;
        }
    }

    /**
     * @param  list<WebhookDelivery>|null  $deliveries
     * @return list<string>
     */
    private function endpointRow(WebhookEndpoint $endpoint, ?array $deliveries, bool $isThisShop): array
    {
        $events = count($endpoint->events) === count(SubscribableWebhookEvents::all()) ? 'all' : implode(', ', $endpoint->events);

        $state = $endpoint->active
            ? 'active'
            : 'disabled: '.WebhookMessages::disabledReason($endpoint->disabledReason);

        $lastSuccess = 'unknown';

        if ($deliveries !== null) {
            $success = array_find($deliveries, static fn (WebhookDelivery $delivery): bool => $delivery->succeededAt instanceof CarbonImmutable);
            $lastSuccess = $success instanceof WebhookDelivery && $success->succeededAt instanceof CarbonInterface ? $this->time($success->succeededAt) : 'none recently';
        }

        return array_map(
            OutputFormatter::escape(...),
            [$endpoint->url.($isThisShop ? ' (this shop)' : ''), $events, $state, $lastSuccess, (string) $endpoint->consecutiveFailures],
        );
    }

    /**
     * @param  list<WebhookDelivery>  $deliveries
     */
    private function printDeliveries(array $deliveries): void
    {
        $this->newLine();

        if ($deliveries === []) {
            $this->line('No deliveries to this shop yet.');

            return;
        }

        $this->line('Latest deliveries to this shop:');

        $this->table(
            ['When', 'Event', 'Status', 'Attempts', 'HTTP', 'Error'],
            array_map(
                fn (WebhookDelivery $delivery): array => array_map(OutputFormatter::escape(...), [
                    $this->time($delivery->createdAt),
                    $delivery->eventType,
                    $delivery->status,
                    (string) $delivery->attempts,
                    $delivery->lastStatusCode === null ? '-' : (string) $delivery->lastStatusCode,
                    $delivery->lastErrorClass ?? '-',
                ]),
                array_slice($deliveries, 0, self::DELIVERIES_SHOWN),
            ),
        );
    }

    private function time(CarbonInterface $time): string
    {
        return $time->copy()->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i');
    }
}
