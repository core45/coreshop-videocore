<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console;

use Core45\VideoCore\Console\Webhooks\ReceiverAddress;
use Core45\VideoCore\Console\Webhooks\WebhookCommandRefused;
use Core45\VideoCore\Console\Webhooks\WebhookMessages;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\SubscribableWebhookEvents;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Data\WebhookEndpointWithSecret;
use Core45\VideoCore\Enums\Ability;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Library\CurrentAccount;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * `videocore:webhooks:register`: registers this shop's receiver at VideoCore (docs/webhook-commands.md).
 * The address comes from the receiver route and `app.url`, never from an argument. The signing secret
 * VideoCore returns is printed once with the `.env` lines to add; this command never writes `.env` and
 * never logs the secret. An endpoint that already has this address is not duplicated: `--rotate` replaces
 * its secret instead.
 *
 * Exit code 0 registered, rotated, or already registered; 1 refused or failed.
 */
#[Description('Register this shop\'s webhook receiver at VideoCore (or rotate its signing secret)')]
#[Signature('videocore:webhooks:register
        {--rotate : Replace the signing secret of the endpoint that already has this address}')]
final class WebhooksRegisterCommand extends Command
{
    public function handle(VideoCoreApi $api): int
    {
        try {
            $url = ReceiverAddress::secureUrl();
        } catch (WebhookCommandRefused $refused) {
            return $this->refuse($refused->getMessage());
        }

        $rotate = (bool) $this->option('rotate');

        try {
            $api->forgetCache();

            $account = $api->account();
            CurrentAccount::remember($account->accountId);

            if (! $account->hasAbility(Ability::WebhooksManage)) {
                return $this->refuse('The API key lacks the webhooks:manage ability. '.WebhookMessages::ABILITY_FIX);
            }

            $existing = $this->endpointWithUrl($api->listWebhookEndpoints(), $url);

            if ($existing instanceof WebhookEndpoint && ! $rotate) {
                return $this->reportExisting($existing);
            }

            if (! $existing instanceof WebhookEndpoint && $rotate) {
                return $this->refuse('No endpoint is registered for '.$url.', so there is no secret to rotate. Run the command without --rotate to register it.');
            }

            $result = $existing instanceof WebhookEndpoint
                ? $api->rotateWebhookSecret($existing->id)
                : $api->createWebhookEndpoint($url, SubscribableWebhookEvents::all());
        } catch (VideoCoreException $exception) {
            return $this->refuse(WebhookMessages::failure($exception));
        }

        $this->printSecret($result, $url, $rotate);

        return self::SUCCESS;
    }

    /**
     * @param  list<WebhookEndpoint>  $endpoints
     */
    private function endpointWithUrl(array $endpoints, string $url): ?WebhookEndpoint
    {
        foreach ($endpoints as $endpoint) {
            if (strtolower(rtrim($endpoint->url, '/')) === strtolower(rtrim($url, '/'))) {
                return $endpoint;
            }
        }

        return null;
    }

    private function reportExisting(WebhookEndpoint $endpoint): int
    {
        $this->info('This shop is already registered at VideoCore (endpoint '.OutputFormatter::escape($endpoint->id).', secret '.OutputFormatter::escape($endpoint->secretHint).'). Nothing was changed.');
        $this->line('To replace its signing secret run: php artisan videocore:webhooks:register --rotate');
        $this->line('VideoCore stops signing with the old secret at once, so update .env right away.');

        if (! $endpoint->active) {
            $this->warn('The endpoint is disabled ('.OutputFormatter::escape(WebhookMessages::disabledReason($endpoint->disabledReason)).'). Reactivate it in VideoCore, then run videocore:webhooks:test.');
        }

        return self::SUCCESS;
    }

    private function printSecret(WebhookEndpointWithSecret $result, string $url, bool $rotated): void
    {
        $this->info(($rotated ? 'Rotated the signing secret of the endpoint ' : 'Registered the endpoint ').OutputFormatter::escape($result->endpoint->id).' for '.OutputFormatter::escape($url).'.');
        $this->newLine();
        $this->line('The secret is shown only now: VideoCore cannot show it again and this command does not save it.');
        $this->line('Add these lines to the shop .env file (this command never edits it):');
        $this->newLine();
        $this->line('VIDEOCORE_WEBHOOKS_ENABLED=true');
        $this->line('VIDEOCORE_WEBHOOK_SECRET='.OutputFormatter::escape($result->secret->reveal()));
        $this->newLine();

        if ($rotated) {
            $this->warn('VideoCore has already stopped signing with the old secret. Until .env is updated the receiver rejects every delivery, and VideoCore retries them.');
            $this->line('First copy the current value of VIDEOCORE_WEBHOOK_SECRET to VIDEOCORE_WEBHOOK_PREVIOUS_SECRET, then set VIDEOCORE_WEBHOOK_SECRET to the new value above.');
            $this->line('Remove VIDEOCORE_WEBHOOK_PREVIOUS_SECRET once the switch is done.');
        }

        $this->line('If the shop caches its configuration, rebuild the cache so the new values load.');
        $this->line('Then run: php artisan videocore:webhooks:test');
    }

    private function refuse(string $sentence): int
    {
        $this->error(OutputFormatter::escape($sentence));

        return self::FAILURE;
    }
}
